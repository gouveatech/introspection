<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Serialization;

use GouveaTech\Introspection\Exception\InvalidSnapshotException;
use GouveaTech\Introspection\Limits;
use GouveaTech\Introspection\Model\Diagnostic;
use GouveaTech\Introspection\Model\Redacted;
use GouveaTech\Introspection\Model\Section;
use GouveaTech\Introspection\Model\SectionStatus;
use GouveaTech\Introspection\Model\Severity;
use GouveaTech\Introspection\Model\Snapshot;
use GouveaTech\Introspection\Model\SnapshotContext;
use GouveaTech\Introspection\Model\Truncated;
use GouveaTech\Introspection\Model\Unavailable;
use GouveaTech\Introspection\Normalization\Limiter;
use GouveaTech\Introspection\Normalization\Normalizer;
use GouveaTech\Introspection\Redaction\RedactionPolicy;
use GouveaTech\Introspection\Redaction\Redactor;
use GouveaTech\Introspection\Version;
use JsonException;

/**
 * Reads a snapshot exported as JSON (schema gouveatech.introspection.snapshot v1), for example to compare it with a
 * fresh one. The document is untrusted: its size and depth are bounded, every field is validated, markers are
 * rebuilt only from their exact shapes, and all data passes through normalization, the redaction policy and the
 * limits again. A document that was truncated on export is refused, because comparing it would report false changes.
 */
final class SnapshotReader
{
    public function __construct(
        private readonly RedactionPolicy $redaction = new RedactionPolicy(),
        private readonly Limits $limits = new Limits(),
        private readonly int $maxBytes = 32 * 1024 * 1024,
    ) {
    }

    public function fromFile(string $path): Snapshot
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidSnapshotException('The snapshot file does not exist or is not readable.');
        }
        $size = filesize($path);
        if ($size === false || $size > $this->maxBytes) {
            throw new InvalidSnapshotException('The snapshot file is larger than the configured limit.');
        }
        $json = file_get_contents($path, false, null, 0, $this->maxBytes + 1);
        if ($json === false) {
            throw new InvalidSnapshotException('The snapshot file could not be read.');
        }

        return $this->fromJson($json);
    }

    public function fromJson(string $json): Snapshot
    {
        if (strlen($json) > $this->maxBytes) {
            throw new InvalidSnapshotException('The snapshot document is larger than the configured limit.');
        }
        try {
            $document = json_decode($json, true, 256, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw new InvalidSnapshotException('The snapshot document is not valid JSON.');
        }
        self::assertNoDuplicateJsonObjectKeys($json);
        if (!is_array($document)) {
            throw new InvalidSnapshotException('The snapshot document must be a JSON object.');
        }

        return $this->fromArray($document);
    }

    /** @param array<mixed> $document */
    public function fromArray(array $document): Snapshot
    {
        self::assertExactKeys($document, ['schema', 'schema_version', 'generator', 'generated_at', 'structural_hash', 'context', 'sections', 'truncated'], 'snapshot');
        if (($document['schema'] ?? null) !== Version::SNAPSHOT_SCHEMA || ($document['schema_version'] ?? null) !== Version::SNAPSHOT_SCHEMA_VERSION) {
            throw new InvalidSnapshotException('The document is not a gouveatech.introspection.snapshot v1 document.');
        }
        if ($document['truncated'] === true) {
            throw new InvalidSnapshotException('The snapshot was truncated when it was exported; export it with larger limits to compare it.');
        }
        if ($document['truncated'] !== false) {
            throw new InvalidSnapshotException('The snapshot truncation flag is invalid.');
        }
        if (!is_string($document['structural_hash']) || preg_match('/\A[a-f0-9]{64}\z/D', $document['structural_hash']) !== 1) {
            throw new InvalidSnapshotException('The snapshot structural hash is missing or invalid.');
        }
        $context = $document['context'] ?? null;
        if (!is_array($context)) {
            throw new InvalidSnapshotException('The snapshot context is missing or invalid.');
        }
        self::assertExactKeys($context, ['label', 'tenant', 'scope_type'], 'snapshot context');
        if (!is_string($context['label'])) {
            throw new InvalidSnapshotException('The snapshot context is missing or invalid.');
        }
        $tenant = $context['tenant'];
        $scope = $context['scope_type'];
        if (($tenant !== null && !is_string($tenant)) || ($scope !== null && !is_string($scope))) {
            throw new InvalidSnapshotException('The snapshot context is invalid.');
        }
        $generator = $document['generator'] ?? null;
        if (!is_array($generator)) {
            throw new InvalidSnapshotException('The snapshot generator is missing or invalid.');
        }
        self::assertExactKeys($generator, ['name', 'version'], 'snapshot generator');
        if ($generator['name'] !== Version::PACKAGE_NAME || !is_string($generator['version'])) {
            throw new InvalidSnapshotException('The snapshot generator is missing or invalid.');
        }
        $version = $generator['version'];
        $generatedAt = $document['generated_at'] ?? null;
        if (!is_string($generatedAt)) {
            throw new InvalidSnapshotException('generated_at is missing.');
        }
        $sections = $document['sections'] ?? null;
        if (!is_array($sections) || !array_is_list($sections) || count($sections) > 10_000) {
            throw new InvalidSnapshotException('sections must be a list.');
        }
        $normalizer = new Normalizer();
        $redactor = new Redactor($this->redaction);
        $limiter = new Limiter($this->limits);
        $read = [];
        foreach ($sections as $section) {
            $read[] = $this->section($section, $normalizer, $redactor, $limiter);
        }
        try {
            $snapshot = new Snapshot((new SnapshotContext($context['label'], $tenant, $scope))->withRedaction($this->redaction), $read, $generatedAt, $version);
        } catch (\GouveaTech\Introspection\Exception\IntrospectionException) {
            throw new InvalidSnapshotException('The snapshot document is invalid.');
        }
        if (!hash_equals($document['structural_hash'], $snapshot->structuralHash())) {
            throw new InvalidSnapshotException('The structural hash does not match the document content (edited, re-redacted or produced with other limits).');
        }

        return $snapshot;
    }

    private function section(mixed $section, Normalizer $normalizer, Redactor $redactor, Limiter $limiter): Section
    {
        if (!is_array($section)) {
            throw new InvalidSnapshotException('Every section needs an id, a category and a status.');
        }
        self::assertExactKeys($section, ['id', 'category', 'status', 'data', 'diagnostics'], 'snapshot section');
        if (!is_string($section['id']) || !is_string($section['category']) || !is_string($section['status'])) {
            throw new InvalidSnapshotException('Every section needs an id, a category and a status.');
        }
        $status = SectionStatus::tryFrom($section['status']) ?? throw new InvalidSnapshotException('A section has an unknown status.');
        $diagnostics = [];
        $rawDiagnostics = $section['diagnostics'];
        if (!is_array($rawDiagnostics) || !array_is_list($rawDiagnostics)) {
            throw new InvalidSnapshotException('Section diagnostics must be a list.');
        }
        foreach ($rawDiagnostics as $diagnostic) {
            if (!is_array($diagnostic)) {
                throw new InvalidSnapshotException('A diagnostic is invalid.');
            }
            self::assertExactKeys($diagnostic, ['severity', 'code', 'message'], 'snapshot diagnostic');
            if (!is_string($diagnostic['code']) || !is_string($diagnostic['message']) || !is_string($diagnostic['severity'])) {
                throw new InvalidSnapshotException('A diagnostic is invalid.');
            }
            $severity = Severity::tryFrom($diagnostic['severity']) ?? throw new InvalidSnapshotException('A diagnostic has an unknown severity.');
            if (preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $diagnostic['code']) !== 1) {
                throw new InvalidSnapshotException('A diagnostic code is invalid.');
            }
            $message = $redactor->redact($normalizer->normalize($diagnostic['message']));
            $diagnostics[] = new Diagnostic($severity, $diagnostic['code'], is_string($message) ? $message : '[redacted diagnostic message]');
        }
        $data = null;
        if ($status === SectionStatus::FAILED && $section['data'] !== null) {
            throw new InvalidSnapshotException('A failed section cannot carry data.');
        }
        if ($status !== SectionStatus::FAILED) {
            if ($section['data'] === null) {
                throw new InvalidSnapshotException('A non-failed section must carry data.');
            }
            $data = $limiter->apply($redactor->redact($normalizer->normalize(self::markers($section['data'], 0))));
        }
        try {
            return new Section($section['id'], $section['category'], $status, $data, $diagnostics);
        } catch (\GouveaTech\Introspection\Exception\IntrospectionException) {
            throw new InvalidSnapshotException('A section is invalid.');
        }
    }

    /** Rebuilds marker objects from their exact exported shapes; any other "$" key is refused. */
    private static function markers(mixed $value, int $depth): mixed
    {
        if ($depth > 128) {
            throw new InvalidSnapshotException('The snapshot data is nested too deeply.');
        }
        if (!is_array($value)) {
            return $value;
        }
        if (array_key_exists('$status', $value)) {
            $status = $value['$status'];
            $keys = array_keys($value);
            sort($keys);
            if (($status === 'unavailable' || $status === 'redacted') && $keys === ['$status', 'reason'] && is_string($value['reason'])) {
                return $status === 'unavailable' ? new Unavailable($value['reason']) : new Redacted($value['reason']);
            }
            $allowedLimits = ['max_depth', 'max_elements', 'max_output_bytes', 'max_string_bytes', 'max_views'];
            if ($status === 'truncated' && in_array($keys, [
                ['$status', 'limit', 'omitted'],
                ['$status', 'limit', 'omitted', 'preview'],
            ], true)
                && is_string($value['limit'] ?? null) && in_array($value['limit'], $allowedLimits, true)
                && is_int($value['omitted'] ?? null) && $value['omitted'] >= 0
                && (!array_key_exists('preview', $value) || is_string($value['preview']))) {
                $preview = array_key_exists('preview', $value) ? $value['preview'] : null;

                return new Truncated($value['limit'], $value['omitted'], $preview);
            }

            throw new InvalidSnapshotException('The snapshot contains a malformed marker.');
        }
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = self::markers($item, $depth + 1);
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $value
     * @param list<string> $expected
     */
    private static function assertExactKeys(array $value, array $expected, string $where): void
    {
        $actual = array_keys($value);
        if (count($actual) !== count($expected)) {
            throw new InvalidSnapshotException('The ' . $where . ' has missing or unknown fields.');
        }
        foreach ($actual as $key) {
            if (!is_string($key) || !in_array($key, $expected, true)) {
                throw new InvalidSnapshotException('The ' . $where . ' has missing or unknown fields.');
            }
        }
        foreach ($expected as $key) {
            if (!array_key_exists($key, $value)) {
                throw new InvalidSnapshotException('The ' . $where . ' has missing or unknown fields.');
            }
        }
    }

    /** Rejects duplicate decoded member names, including names written with different JSON escapes. */
    private static function assertNoDuplicateJsonObjectKeys(string $json): void
    {
        /** @var list<array{type: 'object'|'array', keys: array<string, true>}> $frames */
        $frames = [];
        $length = strlen($json);

        for ($offset = 0; $offset < $length; ++$offset) {
            $character = $json[$offset];
            if ($character === '{') {
                $frames[] = ['type' => 'object', 'keys' => []];
                continue;
            }
            if ($character === '[') {
                $frames[] = ['type' => 'array', 'keys' => []];
                continue;
            }
            if ($character === '}' || $character === ']') {
                array_pop($frames);
                continue;
            }
            if ($character !== '"') {
                continue;
            }

            $start = $offset;
            $hasEscape = false;
            $end = $offset + 1;
            while ($end < $length) {
                if ($json[$end] === '\\') {
                    $hasEscape = true;
                    $end += 2;
                    continue;
                }
                if ($json[$end] === '"') {
                    break;
                }
                ++$end;
            }
            if ($end >= $length) {
                // json_decode already validated the complete document.
                throw new InvalidSnapshotException('The snapshot document is not valid JSON.');
            }

            $after = $end + 1;
            while ($after < $length && in_array($json[$after], [' ', "\t", "\n", "\r"], true)) {
                ++$after;
            }
            $frameIndex = count($frames) - 1;
            if ($after < $length && $json[$after] === ':' && $frameIndex >= 0 && $frames[$frameIndex]['type'] === 'object') {
                if ($hasEscape) {
                    try {
                        $key = json_decode(substr($json, $start, $end - $start + 1), true, 2, JSON_THROW_ON_ERROR);
                    } catch (JsonException) {
                        // json_decode already validated the complete document.
                        throw new InvalidSnapshotException('The snapshot document is not valid JSON.');
                    }
                } else {
                    $key = substr($json, $start + 1, $end - $start - 1);
                }
                if (!is_string($key)) {
                    throw new InvalidSnapshotException('The snapshot document contains an invalid object key.');
                }
                $normalizedKey = "\0" . $key;
                if (isset($frames[$frameIndex]['keys'][$normalizedKey])) {
                    throw new InvalidSnapshotException('The snapshot JSON contains duplicate object keys.');
                }
                $frames[$frameIndex]['keys'][$normalizedKey] = true;
            }
            $offset = $end;
        }
    }
}
