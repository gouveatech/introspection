<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Model;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;
use GouveaTech\Introspection\Normalization\Text;
use GouveaTech\Introspection\Redaction\RedactionPolicy;

/**
 * Where a snapshot was taken. `tenant` binds the snapshot to one tenant (canonical identifier) or to none; snapshots
 * of different tenants are not compared or handed across without an explicit opt-in. `label` and `tenant` enter the
 * structural hash; the execution scope type is informative only. Tenant IDs are intentionally retained for binding
 * and must be treated as internal metadata by consumers.
 */
final class SnapshotContext
{
    public function __construct(
        public readonly string $label = 'application',
        public readonly ?string $tenant = null,
        public readonly ?string $scopeType = null,
    ) {
        foreach (['label' => $label, 'tenant' => $tenant ?? 'x', 'scope type' => $scopeType ?? 'x'] as $name => $value) {
            if ($value === '' || strlen($value) > 200 || preg_match('/[\x00-\x1f\x7f]/', $value) === 1 || preg_match('//u', $value) !== 1) {
                throw new InvalidConfigurationException("The snapshot {$name} must be 1 to 200 bytes of UTF-8 text without control characters.");
            }
        }
    }

    /** @return array{label: string, tenant: ?string, scope_type: ?string} */
    public function toArray(): array
    {
        return ['label' => $this->label, 'tenant' => $this->tenant, 'scope_type' => $this->scopeType];
    }

    /** Returns context text cleaned and redacted before it enters a snapshot or export. */
    public function withRedaction(RedactionPolicy $policy): self
    {
        return new self(
            self::redactedText($this->label, 'snapshot_label', $policy),
            $this->tenant,
            $this->scopeType === null ? null : self::redactedText($this->scopeType, 'snapshot_scope_type', $policy),
        );
    }

    private static function redactedText(string $value, string $owner, RedactionPolicy $policy): string
    {
        $value = Text::clean($value);
        $rule = $policy->matchLiteral($value, $owner);

        return $rule === null ? $value : '[redacted:' . $rule . ']';
    }
}
