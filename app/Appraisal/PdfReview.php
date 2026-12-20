<?php

namespace App\Appraisal;

/**
 * Presentation helper for the appraisal review PDF. Rearranges a frozen snapshot; does not invent figures.
 */
class PdfReview
{
    public static function prepare(array $report): array
    {
        $review = ExecutiveReview::fromSnapshot($report);
        $summary = $report['property_loan_summary'] ?? [];
        $issued = (string) ($report['issued_at'] ?? now()->toIso8601String());

        return [
            'review' => $review,
            'font' => 'DejaVu Sans',
            'logo' => self::logo(),
            'brand' => 'Non-QM Doc AI',
            'tag' => 'NON-QM APPRAISAL REVIEW',
            'reportId' => 'APR-V'.($report['report_version'] ?? 1).'-'.strtoupper(substr((string) ($report['hash'] ?? 'preview'), 0, 8)),
            'issued' => $issued,
            'file' => $summary['file'] ?? ($report['scope']['file'] ?? 'Loan file'),
            'loan_number' => $summary['loan_number'] ?? 'Not reported',
            'borrower' => $summary['borrower'] ?? 'Not reported',
            'notice' => $report['notice'] ?? $review['disclaimer'],
            'findings' => $report['findings'] ?? [],
            'status' => $report['processing_status'] ?? 'NeedsReview',
            'hash' => $report['hash'] ?? '',
            'bars' => self::bars($review),
        ];
    }

    public static function money(?array $metric): string
    {
        return is_array($metric) ? (string) ($metric['display'] ?? ExecutiveReview::NOT_REPORTED) : ExecutiveReview::NOT_REPORTED;
    }

    private static function bars(array $review): array
    {
        $appraised = $review['value']['appraised']['minor'] ?? null;
        $supported = $review['value']['supported']['minor'] ?? null;
        $max = max(1, (int) $appraised, (int) $supported);
        $height = 92.0;

        return [
            'appraised' => [
                'label' => 'Appraised Value',
                'display' => self::money($review['value']['appraised'] ?? null),
                'height' => $appraised ? round($height * $appraised / $max, 1) : 0,
            ],
            'supported' => [
                'label' => 'Supported As-Is',
                'display' => self::money($review['value']['supported'] ?? null),
                'height' => $supported ? round($height * $supported / $max, 1) : 0,
            ],
        ];
    }

    private static function logo(): ?string
    {
        $path = public_path('images/brand/non-qm-doc-icon.png');

        return is_file($path) ? 'data:image/png;base64,'.base64_encode(file_get_contents($path)) : null;
    }

    public static function pill(string $tone): string
    {
        return in_array($tone, ['green', 'amber', 'red', 'blue', 'grey'], true) ? $tone : 'grey';
    }

    public static function fmtFinding(array $finding): array
    {
        $data = isset($finding['data']) && is_array($finding['data']) ? $finding['data'] : $finding;

        return [
            'category' => str_replace('_', ' ', (string) ($data['category'] ?? 'review')),
            'observation' => (string) ($data['observation'] ?? 'Review required'),
            'status' => (string) ($finding['status'] ?? $data['status'] ?? 'open'),
            'what_verify' => (string) ($data['what_verify'] ?? 'Verify Against Program Guidelines'),
        ];
    }
}
