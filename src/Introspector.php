<?php

declare(strict_types=1);

namespace GouveaTech\Introspection;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use GouveaTech\Introspection\Collector\CollectionContext;
use GouveaTech\Introspection\Collector\CollectorInterface;
use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Exception\InvalidMetadataException;
use GouveaTech\Introspection\Exception\IntrospectionException;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Model\Severity;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Normalization\Limiter;
use GouveaTech\Introspection\Normalization\Normalizer;
use GouveaTech\Introspection\Redaction\RedactionPolicy;
use GouveaTech\Introspection\Redaction\Redactor;
use GouveaTech\Introspection\Reflection\ClassLoadingPolicy;
use GouveaTech\Introspection\Reflection\ClassMetadataReader;
use GouveaTech\Introspection\Support\ClassNames;
use GouveaTech\Introspection\Support\PathPolicy;
use GouveaTech\Introspection\Tenancy\ContextProviderInterface;
use GouveaTech\Introspection\Tenancy\FixedContextProvider;
use Throwable;

/**
 * Runs the selected collectors and builds an immutable Snapshot. Each collector output goes through the same
 * pipeline before it can reach a snapshot: normalization (types, UTF-8, control characters), central redaction,
 * then limits. A collector that throws yields a FAILED section with a diagnostic naming only the exception class;
 * the exception message is never copied, because it may carry SQL, DSNs or values.
 *
 * The introspector holds configuration only. Every run creates its own contexts, so concurrent runs in Fibers,
 * successive runs and separate instances never share collected data.
 */
final class Introspector
{
    /** @var array<string, CollectorInterface> */
    private readonly array $collectors;

    private readonly Redactor $redactor;
    private readonly Limiter $limiter;
    private readonly Normalizer $normalizer;
    private readonly ClassMetadataReader $classes;

    /** @var Closure(): DateTimeImmutable */
    private readonly Closure $clock;

    /**
     * @param iterable<CollectorInterface> $collectors
     * @param (callable(): DateTimeImmutable)|null $clock
     */
    public function __construct(
        iterable $collectors,
        private readonly RedactionPolicy $redaction = new RedactionPolicy(),
        private readonly Limits $limits = new Limits(),
        private readonly ContextProviderInterface $context = new FixedContextProvider(),
        ClassLoadingPolicy $classLoading = ClassLoadingPolicy::AUTOLOAD,
        private readonly PathPolicy $paths = new PathPolicy(),
        ?callable $clock = null,
    ) {
        $indexed = [];
        foreach ($collectors as $collector) {
            if (!$collector instanceof CollectorInterface) {
                throw new InvalidConfigurationException('Introspectors accept CollectorInterface implementations only.');
            }
            $id = $collector->id();
            if (preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $id) !== 1 || preg_match('/^[a-z][a-z0-9_-]{0,49}$/D', $collector->category()) !== 1) {
                throw new InvalidConfigurationException('Collector IDs and categories must be short lowercase identifiers.');
            }
            if (isset($indexed[$id])) {
                throw new InvalidConfigurationException("Two collectors use the ID '{$id}'.");
            }
            $indexed[$id] = $collector;
        }
        ksort($indexed, SORT_STRING);
        $this->collectors = $indexed;
        $this->redactor = new Redactor($redaction);
        $this->limiter = new Limiter($limits);
        $this->normalizer = new Normalizer();
        $this->classes = new ClassMetadataReader($classLoading, $paths);
        $this->clock = $clock === null
            ? static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : Closure::fromCallable($clock);
    }

    /** @return array<string, string> collector ID => category */
    public function collectors(): array
    {
        return array_map(static fn (CollectorInterface $c): string => $c->category(), $this->collectors);
    }

    public function redactionPolicy(): RedactionPolicy
    {
        return $this->redaction;
    }

    public function limits(): Limits
    {
        return $this->limits;
    }

    public function snapshot(?Selection $selection = null): Snapshot
    {
        $selection ??= Selection::all();
        $context = $this->context->context()->withRedaction($this->redaction);
        $sections = [];
        foreach ($this->collectors as $id => $collector) {
            if ($selection->includes($id, $collector->category())) {
                $sections[] = $this->run($id, $collector);
            }
        }
        if ($sections === [] && $selection->collectors !== null) {
            throw new InvalidConfigurationException('None of the selected collectors is registered.');
        }
        $generatedAt = ($this->clock)()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');

        return new Snapshot($context, $sections, $generatedAt);
    }

    /** The introspector holds connections and application objects; it is not meant to be stored. */
    public function __serialize(): array
    {
        throw new IntrospectionException('Introspectors cannot be serialized; serialize their snapshots instead.');
    }

    private function run(string $id, CollectorInterface $collector): Section
    {
        $context = new CollectionContext($this->classes, $this->paths);
        $category = $collector->category();
        try {
            $raw = $collector->collect($context);
            $tree = $this->limiter->apply($this->redactor->redact($this->normalizer->normalize($raw)));
        } catch (InvalidMetadataException) {
            return new Section($id, $category, SectionStatus::FAILED, null, [
                ...$this->redactedDiagnostics($context->diagnostics()),
                Diagnostic::error('invalid_metadata', 'The collector returned metadata that is not a plain tree of scalars, arrays and markers.'),
            ]);
        } catch (Throwable $failure) {
            return new Section($id, $category, SectionStatus::FAILED, null, [
                ...$this->redactedDiagnostics($context->diagnostics()),
                Diagnostic::error('collector_failed', 'The collector stopped with ' . ClassNames::display($failure::class) . '; its message is not recorded because it may contain sensitive data.'),
            ]);
        }
        $diagnostics = $this->redactedDiagnostics($context->diagnostics());
        $partial = false;
        foreach ($diagnostics as $diagnostic) {
            $partial = $partial || $diagnostic->severity !== Severity::INFO;
        }

        return new Section($id, $category, $partial ? SectionStatus::PARTIAL : SectionStatus::COMPLETE, $tree, $diagnostics);
    }

    /**
     * Diagnostics are written by collectors; clean and redact them like any other text.
     *
     * @param list<Diagnostic> $diagnostics
     * @return list<Diagnostic>
     */
    private function redactedDiagnostics(array $diagnostics): array
    {
        $result = [];
        foreach ($diagnostics as $diagnostic) {
            $code = preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $diagnostic->code) === 1 ? $diagnostic->code : 'invalid_code';
            $message = $this->redactor->redact($this->normalizer->normalize($diagnostic->message));
            $message = is_string($message) ? Normalization\Text::cut($message, 500) : '[redacted diagnostic message]';
            $result[] = new Diagnostic($diagnostic->severity, $code, $message);
        }

        return $result;
    }
}
