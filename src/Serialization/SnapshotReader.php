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
        if (!is_array($document)) {
            throw new InvalidSnapshotException('The snapshot document must be a JSON object.');
        }

        return $this->fromArray($document);
    }

    /** @param array<mixed> $document */
    public function fromArray(array $document): Snapshot
    {
        if (($document['schema'] ?? null) !== Version::SNAPSHOT_SCHEMA || ($document['schema_version'] ?? null) !== Version::SNAPSHOT_SCHEMA_VERSION) {
            throw new InvalidSnapshotException('The document is not a gouveatech.introspection.snapshot v1 document.');
        }
        if (($document['truncated'] ?? false) === true) {
            throw new InvalidSnapshotException('The snapshot was truncated when it was exported; export it with larger limits to compare it.');
        }
        $context = $document['context'] ?? null;
        if (!is_array($context) || !is_string($context['label'] ?? null)) {
            throw new InvalidSnapshotException('The snapshot context is missing or invalid.');
        }
        $tenant = $context['tenant'] ?? null;
        $scope = $context['scope_type'] ?? null;
        if (($tenant !== null && !is_string($tenant)) || ($scope !== null && !is_string($scope))) {
            throw new InvalidSnapshotException('The snapshot context is invalid.');
        }
        $generator = $document['generator'] ?? null;
        $version = is_array($generator) && is_string($generator['version'] ?? null) ? $generator['version'] : '';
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
            $snapshot = new Snapshot(new SnapshotContext($context['label'], $tenant, $scope), $read, $generatedAt, $version === '' ? '0.0.0' : $version);
        } catch (\GouveaTech\Introspection\Exception\IntrospectionException $invalid) {
            throw new InvalidSnapshotException('The snapshot document is invalid: ' . $invalid->getMessage());
        }
        if (is_string($document['structural_hash'] ?? null) && !hash_equals($document['structural_hash'], $snapshot->structuralHash())) {
            throw new InvalidSnapshotException('The structural hash does not match the document content (edited, re-redacted or produced with other limits).');
        }

        return $snapshot;
    }

    private function section(mixed $section, Normalizer $normalizer, Redactor $redactor, Limiter $limiter): Section
    {
        if (!is_array($section) || !is_string($section['id'] ?? null) || !is_string($section['category'] ?? null) || !is_string($section['status'] ?? null)) {
            throw new InvalidSnapshotException('Every section needs an id, a category and a status.');
        }
        $status = SectionStatus::tryFrom($section['status']) ?? throw new InvalidSnapshotException('A section has an unknown status.');
        $diagnostics = [];
        $rawDiagnostics = $section['diagnostics'] ?? [];
        if (!is_array($rawDiagnostics) || !array_is_list($rawDiagnostics)) {
            throw new InvalidSnapshotException('Section diagnostics must be a list.');
        }
        foreach ($rawDiagnostics as $diagnostic) {
            if (!is_array($diagnostic) || !is_string($diagnostic['code'] ?? null) || !is_string($diagnostic['message'] ?? null) || !is_string($diagnostic['severity'] ?? null)) {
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
        if ($status === SectionStatus::FAILED && ($section['data'] ?? null) !== null) {
            throw new InvalidSnapshotException('A failed section cannot carry data.');
        }
        if ($status !== SectionStatus::FAILED) {
            $data = $limiter->apply($redactor->redact($normalizer->normalize(self::markers($section['data'] ?? null, 0))));
        }
        try {
            return new Section($section['id'], $section['category'], $status, $data, $diagnostics);
        } catch (\GouveaTech\Introspection\Exception\IntrospectionException $invalid) {
            throw new InvalidSnapshotException('A section is invalid: ' . $invalid->getMessage());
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
            if ($status === 'truncated' && is_string($value['limit'] ?? null) && is_int($value['omitted'] ?? null)
                && array_diff($keys, ['$status', 'limit', 'omitted', 'preview']) === []
                && (!isset($value['preview']) || is_string($value['preview']))) {
                $preview = $value['preview'] ?? null;

                return new Truncated($value['limit'], $value['omitted'], is_string($preview) ? $preview : null);
            }

            throw new InvalidSnapshotException('The snapshot contains a malformed marker.');
        }
        $result = [];
        foreach ($value as $key => $item) {
            $result[$key] = self::markers($item, $depth + 1);
        }

        return $result;
    }
}
