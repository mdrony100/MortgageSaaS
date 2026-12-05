<?php

namespace App\Bank;

use App\Models\Organization;

/**
 * Fills a blank statement currency from evidence on the statement itself.
 *
 * The workspace currency (USD today) is used only when nothing on the statement points to another
 * currency. Any foreign currency code or symbol keeps the currency blank so the statement stays flagged
 * and is never converted or mislabelled.
 */
class CurrencyInference
{
    private const FOREIGN_CODES = ['EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'JPY', 'CNY', 'RMB', 'INR', 'BDT', 'PKR', 'MXN', 'CHF', 'HKD', 'SGD', 'ZAR', 'BRL', 'SEK', 'NOK', 'DKK', 'PLN', 'AED', 'SAR', 'KRW', 'PHP', 'NGN', 'TRY', 'ILS', 'THB', 'MYR', 'IDR'];

    private const FOREIGN_SYMBOLS = ['€', '£', '¥', '₹', '৳', '₱', '₩', '₦', '₺', '₪', '฿', 'R$', 'C$', 'CA$', 'A$', 'AU$', 'NZ$', 'MX$', 'HK$', 'S$'];

    public static function workspaceCurrency(?int $organizationId): string
    {
        $preferred = $organizationId ? (Organization::find($organizationId)?->preferences['currency'] ?? null) : null;

        return is_string($preferred) && strlen($preferred) === 3 ? strtoupper($preferred) : 'USD';
    }

    /** @return array{currency: ?string, basis: ?string} */
    public static function infer(array $extraction, string $nativeText, ?int $organizationId): array
    {
        if (! empty($extraction['currency'])) {
            return ['currency' => strtoupper($extraction['currency']), 'basis' => null];
        }
        $evidence = $nativeText;
        foreach (['institution', 'holder', 'designation_source'] as $field) {
            $evidence .= "\n".($extraction[$field] ?? '');
        }
        foreach ($extraction['transactions'] ?? [] as $t) {
            $evidence .= "\n".($t['description'] ?? '').' '.($t['excerpt'] ?? '').' '.($t['original_amount'] ?? '');
        }
        if (self::foreign($evidence)) {
            return ['currency' => null, 'basis' => 'foreign_currency_evidence'];
        }
        $workspace = self::workspaceCurrency($organizationId);
        if ($workspace === 'USD' && preg_match('/\bUSD\b|US\$|U\.S\. dollars?|\$/iu', $evidence)) {
            return ['currency' => 'USD', 'basis' => 'Dollar amounts on the statement with no other currency shown'];
        }

        return ['currency' => $workspace, 'basis' => 'No currency printed; workspace currency '.$workspace.' applied (no other currency shown)'];
    }

    public static function foreign(string $text): bool
    {
        foreach (self::FOREIGN_SYMBOLS as $symbol) {
            if (str_contains($text, $symbol)) {
                return true;
            }
        }

        // Dollar-sign statements from other dollar countries rarely print their code, so a foreign country
        // name or a Canadian postal code also counts as contrary evidence.
        return (bool) preg_match('/\b('.implode('|', self::FOREIGN_CODES).')\b/u', $text)
            || (bool) preg_match('/\b(Canada|Canadian|Australia|Australian|New Zealand|(?<!New )Mexico|Mexican|Hong Kong|Singapore)\b/iu', $text)
            || (bool) preg_match('/\b[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] ?\d[ABCEGHJ-NPRSTV-Z]\d\b/u', $text);
    }
}
