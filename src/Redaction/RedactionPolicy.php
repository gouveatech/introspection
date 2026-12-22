<?php

declare(strict_types=1);

namespace GouveaTech\Introspection\Redaction;

use GouveaTech\Introspection\Exception\InvalidConfigurationException;

/**
 * The single redaction policy every snapshot passes through before it exists. The first line of defence is that
 * collectors select the metadata they emit explicitly (names, types, flags) and never dump objects, configuration,
 * environment variables, container parameter values or table rows. This policy is the second line:
 *
 * - every string in the tree is checked against secret patterns (private keys, JWTs, bearer tokens, URLs with
 *   passwords, key=value credentials, well-known API key formats);
 * - every Literal (a value from the application) is also checked against personal-data patterns, against long
 *   high-entropy strings, and against the name that owns it (a default of a "password" column is redacted).
 *
 * The built-in rules cannot be removed. Consumers may add name and value patterns (PCRE strings, validated here)
 * and may redact every literal. A match replaces the whole value with a Redacted marker naming the rule.
 */
final class RedactionPolicy
{
    /** @var array<string, string> rule => pattern, matched against owner names of literals */
    private const NAME_RULES = [
        'sensitive_name' => '/pass(?:word|wd|phrase)?|pwd|secret|token|api[_-]?key|apikey|private[_-]?key|credential|cookie|session|authori[sz]ation|bearer|salt|signature|otp|totp|mfa|dsn|conn(?:ection)?[_-]?str|cvv|card[_-]?num|iban/i',
        'personal_name' => '/e[_-]?mail|phone|telefone|celular|cpf|cnpj|\brg\b|ssn|birth|nascimento|document|address|endereco|\bcep\b|zip[_-]?code|salary|salario|\bip[_-]?addr/i',
    ];

    /** @var array<string, string> rule => pattern, matched against every string */
    private const SECRET_RULES = [
        'private_key' => '/-----BEGIN [A-Z0-9 ]*PRIVATE KEY-----/',
        'jwt' => '/\beyJ[A-Za-z0-9_-]{6,}\.[A-Za-z0-9_-]{6,}\.[A-Za-z0-9_-]{6,}/',
        'bearer_token' => '/\bbearer\s+[A-Za-z0-9._~+\/=-]{12,}/i',
        'url_credentials' => '/[A-Za-z][A-Za-z0-9+.-]*:\/\/[^\/\s:@]*:[^\/\s@]+@/',
        'credential_assignment' => '/\b(?:password|passwd|pwd|secret|token|api[_-]?key|client[_-]?secret|access[_-]?key|auth)\s*[=:]\s*[^\s;,&]+/i',
        'aws_access_key' => '/\b(?:AKIA|ASIA)[A-Z0-9]{16}\b/',
        'github_token' => '/\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{30,})/',
        'slack_token' => '/\bxox[abprs]-[A-Za-z0-9-]{10,}/',
        'api_secret_key' => '/\b(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{16,}/',
        'google_api_key' => '/\bAIza[0-9A-Za-z_-]{35}/',
        'cookie_header' => '/\b(?:set-)?cookie\s*:\s*\S+=/i',
    ];

    /** @var array<string, string> rule => pattern, matched against string literals only */
    private const LITERAL_RULES = [
        'personal_data_email' => '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
        'personal_data_cpf' => '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/',
        'personal_data_cnpj' => '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/',
        'personal_data_phone' => '/^\s*\+?(?:\d{1,3}[\s.-]?)?\(?\d{2,3}\)?[\s.-]?\d{4,5}[\s.-]?\d{4}\s*$/',
        'high_entropy' => '/(?=[A-Za-z0-9+\/_=-]{32,})(?=[^\s]*[A-Z])(?=[^\s]*[a-z])(?=[^\s]*\d)[A-Za-z0-9+\/_=-]{32,}/',
        'hex_secret' => '/\b[0-9a-fA-F]{32,}\b/',
    ];

    /** @var array<string, string> */
    private readonly array $extraNameRules;

    /** @var array<string, string> */
    private readonly array $extraValueRules;

    /**
     * @param array<string, string> $extraNamePatterns rule name => PCRE pattern matched against literal owner names
     * @param array<string, string> $extraValuePatterns rule name => PCRE pattern matched against every string
     */
    public function __construct(
        public readonly LiteralMode $literals = LiteralMode::CHECKED,
        array $extraNamePatterns = [],
        array $extraValuePatterns = [],
    ) {
        $this->extraNameRules = self::validated($extraNamePatterns);
        $this->extraValueRules = self::validated($extraValuePatterns);
    }

    public static function default(): self
    {
        return new self();
    }

    /** The rule that redacts this string wherever it appears, or null. */
    public function matchSecret(string $value): ?string
    {
        foreach ([...self::SECRET_RULES, ...$this->extraValueRules] as $rule => $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return $rule;
            }
        }

        return null;
    }

    /** The rule that redacts this application value owned by $owner, or null. */
    public function matchLiteral(string|int|float|bool|null $value, string $owner): ?string
    {
        if ($this->literals === LiteralMode::REDACT_ALL) {
            return 'literal_policy';
        }
        foreach ([...self::NAME_RULES, ...$this->extraNameRules] as $rule => $pattern) {
            if (preg_match($pattern, $owner) === 1) {
                return $rule;
            }
        }
        if (!is_string($value)) {
            return null;
        }
        $secret = $this->matchSecret($value);
        if ($secret !== null) {
            return $secret;
        }
        foreach (self::LITERAL_RULES as $rule => $pattern) {
            if (preg_match($pattern, $value) === 1) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $patterns
     * @return array<string, string>
     */
    private static function validated(array $patterns): array
    {
        $rules = [];
        foreach ($patterns as $rule => $pattern) {
            if (!is_string($rule) || preg_match('/^[a-z][a-z0-9_]{0,49}$/D', $rule) !== 1) {
                throw new InvalidConfigurationException('Redaction rule names must be short lowercase identifiers.');
            }
            if (isset(self::NAME_RULES[$rule]) || isset(self::SECRET_RULES[$rule]) || isset(self::LITERAL_RULES[$rule])) {
                throw new InvalidConfigurationException("The redaction rule '{$rule}' is built in and cannot be replaced.");
            }
            if (!is_string($pattern) || strlen($pattern) > 1000 || @preg_match($pattern, '') === false) {
                throw new InvalidConfigurationException("The redaction rule '{$rule}' is not a valid PCRE pattern.");
            }
            $rules[$rule] = $pattern;
        }

        return $rules;
    }
}
