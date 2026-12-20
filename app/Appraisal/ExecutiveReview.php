<?php

namespace App\Appraisal;

use App\Bank\Money;
use App\Models\Review\Run;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Builds the Non-QM executive appraisal review from extracted facts.
 * Figures are taken from the uploaded appraisal (or derived only by arithmetic on those figures).
 * Missing source values stay "Not reported" / "N/A" and are never invented.
 */
class ExecutiveReview
{
    public const NOT_REPORTED = 'Not reported';

    public const NA = 'N/A';

    public static function fromRun(Run $r): array
    {
        return self::build(Store::facts($r), Store::findings($r), Store::latest($r, 'calculation')['data'] ?? null, $r->context ?? [], [
            'status' => $r->status,
            'error' => $r->error,
        ]);
    }

    public static function fromSnapshot(array $report): array
    {
        if (isset($report['executive_review']) && is_array($report['executive_review']) && ($report['executive_review']['schema_version'] ?? null) === 2) {
            return self::normalize($report['executive_review']);
        }

        return self::build(
            $report['facts'] ?? [],
            $report['findings'] ?? [],
            $report['calculation'] ?? null,
            $report['scope'] ?? ($report['property_loan_summary']['loan_context'] ?? []),
            ['status' => $report['processing_status'] ?? null, 'error' => $report['processing_error'] ?? null],
        );
    }

    public static function build(array $facts, array $findings = [], ?array $calculation = null, array $context = [], array $processing = []): array
    {
        $index = self::indexFacts($facts);
        $appraised = self::moneyField($index, ['appraised_value']);
        $comps = self::comparables($index);
        $adjusted = array_values(array_filter(array_map(fn ($c) => $c['adjusted_minor'], $comps), fn ($v) => $v !== null));
        $prices = array_values(array_filter(array_map(fn ($c) => $c['price_minor'], $comps), fn ($v) => $v !== null));
        $supportPool = $adjusted !== [] ? $adjusted : $prices;
        $supported = $supportPool !== [] ? self::medianMinor($supportPool) : null;
        $low = $supportPool !== [] ? min($supportPool) : null;
        $high = $supportPool !== [] ? max($supportPool) : null;
        $average = $supportPool !== [] ? self::averageMinor($supportPool) : null;
        $variance = ($appraised['minor'] !== null && $supported !== null && $appraised['minor'] !== 0)
            ? self::percent(($supported - $appraised['minor']) / $appraised['minor'] * 100)
            : null;
        $outsideRange = $appraised['minor'] !== null && $low !== null && $high !== null && ($appraised['minor'] < $low || $appraised['minor'] > $high);

        $condition = self::textField($index, ['condition', 'condition_rating', 'quality']);
        $rent = self::monthlyRent($index);
        $annualized = $rent['minor'] !== null ? $rent['minor'] * 12 : null;
        $yieldBasis = $appraised['minor'] ?? $supported;
        $grossReturn = ($annualized !== null && $yieldBasis) ? self::percent($annualized / $yieldBasis * 100) : null;

        $flags = self::flags($index, $comps, $findings, $appraised, $supported, $outsideRange, $variance, $rent, $context);
        $assessment = self::assessment($flags, $appraised, $comps, $index, $processing);
        $narrative = self::narrative($index, $appraised, $supported, $variance, $condition, $rent, $comps, $assessment, $context);

        $review = [
            'schema_version' => 2,
            'brand' => 'Non-QM Doc AI',
            'title' => 'Non-QM Appraisal Review',
            'assessment' => $assessment['label'],
            'assessment_tone' => $assessment['tone'],
            'assessment_meaning' => $assessment['meaning'],
            'narrative' => $narrative,
            'property' => [
                'address' => self::display(self::textField($index, ['address'])),
                'parcel' => self::display(self::textField($index, ['parcel'])),
                'property_type' => self::display(self::textField($index, ['property_type'])),
                'units' => self::display(self::textField($index, ['units'])),
                'gla' => self::display(self::textField($index, ['gla', 'gross_living_area', 'living_area'])),
                'beds' => self::display(self::textField($index, ['beds', 'bedrooms'])),
                'baths' => self::display(self::textField($index, ['baths', 'bathrooms'])),
                'year_built' => self::display(self::textField($index, ['year_built', 'year'])),
                'site_area' => self::display(self::textField($index, ['site_area'])),
                'adu' => self::display(self::textField($index, ['adu'])),
                'zoning' => self::display(self::textField($index, ['zoning'])),
                'occupancy' => self::displayValue($context['loan_occupancy'] ?? null),
                'transaction' => self::displayValue($context['transaction'] ?? null),
                'form' => self::display(self::textField($index, ['form'])),
                'effective_date' => self::display(self::textField($index, ['effective_date', 'inspection_date'])),
                'report_date' => self::display(self::textField($index, ['report_date'])),
                'appraiser' => self::display(self::textField($index, ['appraiser'])),
            ],
            'value' => [
                'appraised' => self::metricMoney($appraised, 'Extracted from the appraisal'),
                'supported' => self::metricMinor($supported, $supportPool === [] ? self::NOT_REPORTED : ($adjusted !== [] ? 'Median of adjusted comparable indications reported in this appraisal' : 'Median of comparable sale prices reported in this appraisal')),
                'supported_basis' => $supportPool === []
                    ? 'Supported As-Is cannot be derived because comparable indications were not reported in the uploaded appraisal.'
                    : ($adjusted !== []
                        ? 'Supported As-Is is the median of adjusted comparable indications reported in this appraisal. It is not an independent appraisal or MLS valuation.'
                        : 'Adjusted indications were not reported; the median uses comparable sale prices reported in this appraisal. It is not an independent appraisal or MLS valuation.'),
                'variance_percent' => $variance === null ? self::NA : $variance.'%',
                'variance_note' => $variance === null ? 'Variance needs both an appraised value and comparable indications from the appraisal.' : 'Variance is supported As-Is versus the appraised value reported in the appraisal.',
                'range' => [
                    'low' => self::metricMinor($low, $low === null ? self::NOT_REPORTED : 'Lowest comparable indication reported in this appraisal'),
                    'average' => self::metricMinor($average, $average === null ? self::NOT_REPORTED : 'Average of comparable indications reported in this appraisal'),
                    'high' => self::metricMinor($high, $high === null ? self::NOT_REPORTED : 'Highest comparable indication reported in this appraisal'),
                ],
                'outside_range' => $outsideRange,
            ],
            'condition' => [
                'rating' => self::display($condition),
                'quality' => self::display(self::textField($index, ['quality'])),
                'repairs' => self::display(self::textField($index, ['repairs'])),
                'deferred_maintenance' => self::display(self::textField($index, ['deferred_maintenance'])),
                'subject_to' => self::display(self::textField($index, ['subject_to', 'value_condition'])),
                'score_note' => $condition['value'] === null ? 'Condition was not reported in the uploaded appraisal.' : 'Condition is the rating reported in the appraisal, not an independent inspection score.',
            ],
            'rental' => [
                'monthly_rent' => self::metricMoney($rent, $rent['source']),
                'annualized_rent' => self::metricMinor($annualized, $annualized === null ? self::NOT_REPORTED : 'Calculated as extracted monthly rent × 12. Not estimated when rent is missing.'),
                'gross_return' => $grossReturn === null ? ['display' => self::NA, 'source' => 'Gross rental return needs extracted rent and a reported value.'] : ['display' => $grossReturn.'%', 'source' => 'Calculated as annualized extracted rent divided by the appraised value (or supported As-Is when appraised value is missing).'],
                'present' => $rent['minor'] !== null,
            ],
            'market' => [
                'location_type' => self::display(self::textField($index, ['location_type', 'neighborhood', 'location'])),
                'demand' => self::display(self::textField($index, ['market_demand', 'demand'])),
                'inventory' => self::display(self::textField($index, ['inventory'])),
                'marketing_time' => self::display(self::textField($index, ['marketing_time', 'median_tts'])),
                'market_trend' => self::display(self::textField($index, ['market_trends', 'market_trend'])),
                'percent_remodeled' => self::display(self::textField($index, ['percent_remodeled'])),
                'note' => 'Neighborhood metrics appear only when the uploaded appraisal reports them. This review does not pull MLS inventory or remodel rates.',
            ],
            'comps' => $comps,
            'comp_summary' => self::compSummary($comps, $index),
            'adjustments' => self::adjustmentSummary($comps),
            'checks' => self::checks($index, $comps, $appraised, $supported, $outsideRange, $rent, $condition),
            'flags' => $flags,
            'actions' => self::actions($flags, $context, $rent),
            'calculation' => [
                'market_dscr' => $calculation['market_dscr']['display'] ?? self::NA,
                'qualifying_dscr' => $calculation['qualifying_dscr']['display'] ?? self::NA,
                'ltv' => $calculation['ltv']['display_percent'] ?? self::NA,
            ],
            'disclaimer' => 'Non-QM Doc AI prepared this document review from the uploaded appraisal. It is not an appraisal, appraisal review certification, independent opinion of value, loan approval, or underwriting sign-off. Figures labeled Not reported were omitted by the source document and were not estimated.',
        ];

        return self::normalize($review);
    }

    public static function normalize(?array $review): array
    {
        $review = is_array($review) ? $review : [];
        $blankMetric = ['display' => self::NOT_REPORTED, 'source' => self::NOT_REPORTED, 'minor' => null];
        $defaults = [
            'schema_version' => 2,
            'brand' => 'Non-QM Doc AI',
            'title' => 'Non-QM Appraisal Review',
            'assessment' => 'Review Required',
            'assessment_tone' => 'amber',
            'assessment_meaning' => 'This review record is incomplete or from an earlier format. Missing figures are shown as Not reported.',
            'narrative' => 'Open the extracted facts and original appraisal pages. Figures that were not stored on this review remain Not reported.',
            'property' => [],
            'value' => ['appraised' => $blankMetric, 'supported' => $blankMetric, 'supported_basis' => '', 'variance_percent' => self::NA, 'variance_note' => '', 'range' => ['low' => $blankMetric, 'average' => $blankMetric, 'high' => $blankMetric], 'outside_range' => false],
            'condition' => ['rating' => self::NOT_REPORTED, 'quality' => self::NOT_REPORTED, 'repairs' => self::NOT_REPORTED, 'deferred_maintenance' => self::NOT_REPORTED, 'subject_to' => self::NOT_REPORTED, 'score_note' => ''],
            'rental' => ['monthly_rent' => $blankMetric, 'annualized_rent' => $blankMetric, 'gross_return' => ['display' => self::NA, 'source' => ''], 'present' => false],
            'market' => ['location_type' => self::NOT_REPORTED, 'demand' => self::NOT_REPORTED, 'inventory' => self::NOT_REPORTED, 'marketing_time' => self::NOT_REPORTED, 'market_trend' => self::NOT_REPORTED, 'percent_remodeled' => self::NOT_REPORTED, 'note' => ''],
            'comps' => [],
            'comp_summary' => ['count' => 0, 'narrative' => self::NOT_REPORTED, 'distance_range' => self::NA, 'sale_price_range' => self::NA, 'notes' => []],
            'adjustments' => ['average_net' => self::NA, 'average_gross_percent' => self::NA, 'notes' => []],
            'checks' => [],
            'flags' => [],
            'actions' => [],
            'calculation' => ['market_dscr' => self::NA, 'qualifying_dscr' => self::NA, 'ltv' => self::NA],
            'disclaimer' => 'Non-QM Doc AI prepared this document review from the uploaded appraisal. It is not an appraisal, loan approval, or underwriting sign-off.',
        ];
        $out = array_replace_recursive($defaults, $review);
        $out['schema_version'] = 2;
        $out['brand'] = 'Non-QM Doc AI';
        $out['assessment'] = in_array($out['assessment'] ?? '', ['Pass', 'Caution', 'Fail', 'Review Required'], true) ? $out['assessment'] : 'Review Required';
        $out['assessment_tone'] = $out['assessment_tone'] ?? 'amber';
        $out['comps'] = is_array($out['comps'] ?? null) ? array_values($out['comps']) : [];
        $out['flags'] = is_array($out['flags'] ?? null) ? array_values($out['flags']) : [];
        $out['actions'] = is_array($out['actions'] ?? null) ? array_values($out['actions']) : [];
        $out['checks'] = is_array($out['checks'] ?? null) ? array_values($out['checks']) : [];
        foreach (['appraised', 'supported'] as $k) {
            $out['value'][$k] = array_replace($blankMetric, is_array($out['value'][$k] ?? null) ? $out['value'][$k] : []);
        }
        foreach (['low', 'average', 'high'] as $k) {
            $out['value']['range'][$k] = array_replace($blankMetric, is_array($out['value']['range'][$k] ?? null) ? $out['value']['range'][$k] : []);
        }

        return $out;
    }

    private static function indexFacts(array $facts): array
    {
        $index = [];
        foreach ($facts as $fact) {
            if (! is_array($fact)) {
                continue;
            }
            $data = isset($fact['data']) && is_array($fact['data']) ? $fact['data'] : $fact;
            $key = (string) ($data['key'] ?? $fact['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $unit = $data['unit'] ?? $fact['unit'] ?? null;
            $value = $fact['confirmation']['value'] ?? $data['normalized'] ?? $data['raw'] ?? $fact['normalized'] ?? $fact['value'] ?? null;
            if (is_array($value)) {
                $value = json_encode($value);
            }
            $value = $value === null ? null : trim((string) $value);
            if ($value === '') {
                $value = null;
            }
            $index[] = [
                'key' => $key,
                'unit' => $unit === null || $unit === '' ? null : (string) $unit,
                'value' => $value,
                'page' => $data['page'] ?? $fact['page'] ?? null,
                'status' => $data['status'] ?? $fact['status'] ?? null,
            ];
        }

        return $index;
    }

    private static function textField(array $index, array $keys): array
    {
        foreach ($keys as $key) {
            foreach ($index as $row) {
                if ($row['key'] === $key && $row['unit'] === null && $row['value'] !== null) {
                    return $row;
                }
            }
            foreach ($index as $row) {
                if ($row['key'] === $key && $row['value'] !== null) {
                    return $row;
                }
            }
        }

        return ['key' => $keys[0], 'unit' => null, 'value' => null, 'page' => null, 'status' => 'missing'];
    }

    private static function moneyField(array $index, array $keys): array
    {
        $field = self::textField($index, $keys);
        $decimal = self::decimal($field['value']);

        return $field + ['decimal' => $decimal, 'minor' => $decimal === null ? null : self::minor($decimal)];
    }

    private static function monthlyRent(array $index): array
    {
        $unitRents = [];
        foreach ($index as $row) {
            if (! in_array($row['key'], ['market_rent', 'rental_schedule.market_rent', 'estimated_rent', 'rent'], true)) {
                continue;
            }
            $decimal = self::decimal($row['value']);
            if ($decimal === null) {
                continue;
            }
            $unit = $row['unit'] ?? '_property';
            $unitRents[$unit] = ['decimal' => $decimal, 'minor' => self::minor($decimal), 'page' => $row['page'], 'key' => $row['key']];
        }
        if ($unitRents !== []) {
            $minor = array_sum(array_column($unitRents, 'minor'));

            return ['value' => Money::dollars($minor), 'decimal' => Money::dollars($minor), 'minor' => $minor, 'source' => 'Extracted from the appraisal rent schedule', 'page' => array_values($unitRents)[0]['page']];
        }
        $field = self::moneyField($index, ['comparable_rents']);
        if ($field['minor'] !== null) {
            return $field + ['source' => 'Extracted from comparable rent reported in the appraisal'];
        }

        return ['value' => null, 'decimal' => null, 'minor' => null, 'source' => self::NOT_REPORTED, 'page' => null];
    }

    private static function comparables(array $index): array
    {
        $groups = [];
        foreach ($index as $row) {
            if (! str_starts_with($row['key'], 'comparable.') || $row['unit'] === null) {
                continue;
            }
            $groups[$row['unit']][$row['key']] = $row;
        }
        ksort($groups, SORT_NATURAL);
        $out = [];
        $n = 1;
        foreach ($groups as $id => $fields) {
            $price = self::decimal($fields['comparable.price']['value'] ?? null);
            $adjusted = self::decimal($fields['comparable.adjusted_value']['value'] ?? null);
            $net = self::decimal($fields['comparable.net_adjustment']['value'] ?? null);
            $gross = self::decimal($fields['comparable.gross_adjustment']['value'] ?? null);
            $priceMinor = $price === null ? null : self::minor($price);
            $netPct = ($priceMinor && $net !== null && $priceMinor !== 0) ? self::percent(self::minor($net) / $priceMinor * 100) : null;
            $grossPct = ($priceMinor && $gross !== null && $priceMinor !== 0) ? self::percent(abs(self::minor($gross)) / $priceMinor * 100) : null;
            $gla = $fields['comparable.gla']['value'] ?? $fields['comparable.living_area']['value'] ?? null;
            $out[] = [
                'id' => (string) $id,
                'label' => 'Comp '.$n,
                'address' => self::gridValue($fields['comparable.address']['value'] ?? null),
                'distance' => self::gridValue($fields['comparable.distance']['value'] ?? null),
                'gla' => self::gridValue($gla),
                'beds' => self::gridValue($fields['comparable.beds']['value'] ?? null),
                'baths' => self::gridValue($fields['comparable.baths']['value'] ?? null),
                'year_built' => self::gridValue($fields['comparable.year_built']['value'] ?? $fields['comparable.age']['value'] ?? null),
                'sale_date' => self::gridValue($fields['comparable.sale_date']['value'] ?? null),
                'condition' => self::gridValue($fields['comparable.condition']['value'] ?? null),
                'price' => $price === null ? self::NA : self::moneyDisplay($price),
                'price_minor' => $priceMinor,
                'net_adjustment' => $net === null ? self::NA : self::moneyDisplay($net),
                'gross_adjustment' => $gross === null ? self::NA : self::moneyDisplay($gross),
                'net_adjustment_percent' => $netPct === null ? self::NA : $netPct.'%',
                'gross_adjustment_percent' => $grossPct === null ? self::NA : $grossPct.'%',
                'adjusted_value' => $adjusted === null ? self::NA : self::moneyDisplay($adjusted),
                'adjusted_minor' => $adjusted === null ? null : self::minor($adjusted),
                'explanation' => self::displayValue($fields['comparable.explanation']['value'] ?? null),
                'page' => $fields['comparable.price']['page'] ?? $fields['comparable.adjusted_value']['page'] ?? null,
            ];
            $n++;
        }

        return $out;
    }

    private static function flags(array $index, array $comps, array $findings, array $appraised, ?int $supported, bool $outsideRange, ?string $variance, array $rent, array $context): array
    {
        $flags = [];
        if ($appraised['minor'] === null) {
            $flags[] = self::flag('high', 'Appraised value missing', 'The uploaded appraisal did not yield a usable appraised value. No value was inferred.', 'Confirm the opinion of value on the appraisal form.');
        }
        if ($comps === [] && self::textField($index, ['comparables'])['value'] === null) {
            $flags[] = self::flag('high', 'Comparable sales missing', 'Comparable sale details were not reported in a structured form in the uploaded appraisal.', 'Review the sales comparison grid on the original appraisal.');
        }
        if ($outsideRange) {
            $flags[] = self::flag('high', 'Appraised value outside comparable range', 'The appraised value sits outside the low/high range of comparable indications reported in this appraisal.', 'Reconcile the appraisal value conclusion against the reported adjusted comparable indications.');
        } elseif ($variance !== null && abs((float) $variance) >= 5) {
            $flags[] = self::flag('medium', 'Value variance versus comparable indications', 'Supported As-Is differs from the appraised value by '.$variance.'%. This is a document-review observation, not a program threshold.', 'Verify Against Program Guidelines and the appraisal reconciliation.');
        }
        foreach ($comps as $comp) {
            if ($comp['gross_adjustment_percent'] !== self::NA && abs((float) $comp['gross_adjustment_percent']) >= 15) {
                $flags[] = self::flag('medium', $comp['label'].' gross adjustment', $comp['label'].' shows a reported gross adjustment of '.$comp['gross_adjustment_percent'].' of sale price. Verify Against Program Guidelines; no universal adjustment limit is applied.', 'Review the adjustment support for '.$comp['label'].'.');
            }
            if ($comp['price_minor'] !== null && $comp['adjusted_minor'] !== null && $comp['net_adjustment'] !== self::NA) {
                $netDecimal = self::decimal($comp['net_adjustment']);
                $net = $netDecimal === null ? 0 : self::minor($netDecimal);
                if ($comp['adjusted_minor'] !== $comp['price_minor'] + $net) {
                    $flags[] = self::flag('high', $comp['label'].' arithmetic', $comp['label'].' sale price plus reported net adjustment does not equal the reported adjusted indication.', 'Check the original comparable grid; extraction error remains possible.');
                }
            }
        }
        if (self::textField($index, ['adu'])['value'] !== null) {
            $flags[] = self::flag('medium', 'ADU reported', 'The appraisal reports an ADU or accessory unit. Confirm property type, rental contribution, and program treatment.', 'Verify ADU legality, rent, and whether the sales comparison treated the ADU consistently.');
        }
        if (($context['loan_occupancy'] ?? '') === 'investment' && $rent['minor'] === null) {
            $flags[] = self::flag('medium', 'Market rent not reported', 'This file is marked investment occupancy, and market rent was not reported in the uploaded appraisal.', 'Obtain Form 1007 / 1025 rent schedule or other program-required rent evidence.');
        }
        foreach ($findings as $finding) {
            $data = isset($finding['data']) && is_array($finding['data']) ? $finding['data'] : $finding;
            $status = $finding['status'] ?? $data['status'] ?? 'open';
            if (in_array($status, ['reviewed', 'resolved', 'dismissed'], true)) {
                continue;
            }
            $category = (string) ($data['category'] ?? 'review');
            $observation = (string) ($data['observation'] ?? '');
            if ($observation === '') {
                continue;
            }
            $severity = in_array($category, ['appraisal_inconsistency', 'missing_evidence', 'scope_limitation'], true) ? 'medium' : 'low';
            if (str_contains(strtolower($observation), 'conflict') || str_contains(strtolower($category), 'inconsistency')) {
                $severity = 'high';
            }
            $flags[] = self::flag($severity, str_replace('_', ' ', $category), $observation, (string) ($data['what_verify'] ?? 'Verify Against Program Guidelines'));
        }

        return array_slice($flags, 0, 40);
    }

    private static function assessment(array $flags, array $appraised, array $comps, array $index, array $processing): array
    {
        $high = count(array_filter($flags, fn ($f) => ($f['severity'] ?? '') === 'high'));
        $incomplete = in_array($processing['status'] ?? '', ['Queued', 'Validating', 'Extracting', 'Analyzing', 'Failed'], true);
        if ($incomplete || $appraised['minor'] === null || ($comps === [] && self::textField($index, ['comparables'])['value'] === null)) {
            return ['label' => 'Review Required', 'tone' => 'amber', 'meaning' => 'Key appraisal evidence is missing, still processing, or not yet structured. A person must complete the review.'];
        }
        if ($high > 0) {
            return ['label' => 'Fail', 'tone' => 'red', 'meaning' => 'Material support issues were found in the uploaded appraisal. This is not a loan denial; it flags items that need underwriting attention.'];
        }
        if ($flags !== []) {
            return ['label' => 'Caution', 'tone' => 'amber', 'meaning' => 'The appraisal can be reviewed, and one or more items still need a person to confirm them against program guidelines.'];
        }

        return ['label' => 'Pass', 'tone' => 'green', 'meaning' => 'Reported value, comps, and condition are present and internally consistent on this document review. A person still completes underwriting.'];
    }

    private static function narrative(array $index, array $appraised, ?int $supported, ?string $variance, array $condition, array $rent, array $comps, array $assessment, array $context): string
    {
        $parts = [];
        $address = self::textField($index, ['address'])['value'];
        $parts[] = $address ? 'Subject property: '.$address.'.' : 'Subject address was not reported in the uploaded appraisal.';
        $parts[] = $appraised['minor'] === null ? 'Appraised value: Not reported.' : 'Appraised value: '.self::moneyDisplay($appraised['decimal']).'.';
        $parts[] = $supported === null ? 'Supported As-Is: Not reported, because comparable indications were not extracted.' : 'Supported As-Is from the appraisal’s own comparable indications: '.self::moneyDisplay(Money::dollars($supported)).($variance === null ? '.' : ' ('.$variance.'% variance versus the appraised value).');
        $parts[] = $condition['value'] === null ? 'Condition: Not reported.' : 'Reported condition: '.$condition['value'].'.';
        $parts[] = $comps === [] ? 'Structured comparable sales: Not reported.' : count($comps).' comparable sale'.(count($comps) === 1 ? '' : 's').' were structured from the appraisal.';
        if (($context['loan_occupancy'] ?? '') === 'investment' || $rent['minor'] !== null) {
            $parts[] = $rent['minor'] === null ? 'Market rent: Not reported in the uploaded appraisal.' : 'Extracted monthly rent: '.self::moneyDisplay($rent['decimal']).'.';
        }
        $parts[] = 'Assessment: '.$assessment['label'].'. '.$assessment['meaning'];

        return implode(' ', $parts);
    }

    private static function compSummary(array $comps, array $index): array
    {
        $distances = [];
        $prices = [];
        foreach ($comps as $comp) {
            $d = self::decimal(in_array($comp['distance'], [self::NOT_REPORTED, self::NA], true) ? null : $comp['distance']);
            if ($d !== null) {
                $distances[] = (float) $d;
            }
            if ($comp['price_minor'] !== null) {
                $prices[] = $comp['price_minor'];
            }
        }
        $notes = [];
        if ($comps === []) {
            $notes[] = self::textField($index, ['comparables'])['value'] ?? 'Comparable sale rows were not extracted. Review the original sales comparison grid.';
        } else {
            $notes[] = count($comps).' comparable'.(count($comps) === 1 ? '' : 's').' structured from the appraisal. Distances, GLA, age, sale dates, and condition ratings are shown only when reported.';
            $missingAdj = count(array_filter($comps, fn ($c) => $c['adjusted_value'] === self::NA));
            if ($missingAdj) {
                $notes[] = $missingAdj.' comparable'.($missingAdj === 1 ? '' : 's').' did not report an adjusted indication.';
            }
        }

        return [
            'count' => count($comps),
            'narrative' => self::display(self::textField($index, ['comparables', 'reconciliation'])),
            'distance_range' => $distances === [] ? self::NA : (min($distances).' – '.max($distances).' miles'),
            'sale_price_range' => $prices === [] ? self::NA : (self::moneyDisplay(Money::dollars(min($prices))).' – '.self::moneyDisplay(Money::dollars(max($prices)))),
            'notes' => $notes,
        ];
    }

    private static function adjustmentSummary(array $comps): array
    {
        $nets = [];
        $grossPct = [];
        foreach ($comps as $comp) {
            $net = self::decimal(in_array($comp['net_adjustment'], [self::NOT_REPORTED, self::NA], true) ? null : $comp['net_adjustment']);
            if ($net !== null) {
                $nets[] = self::minor($net);
            }
            if ($comp['gross_adjustment_percent'] !== self::NA) {
                $grossPct[] = (float) $comp['gross_adjustment_percent'];
            }
        }
        $notes = [];
        if ($nets === [] && $grossPct === []) {
            $notes[] = 'Net and gross adjustments were not reported on structured comparable rows.';
        } else {
            $notes[] = 'Adjustment percentages are calculated from figures reported on the appraisal comparable grid.';
        }

        return [
            'average_net' => $nets === [] ? self::NA : self::moneyDisplay(Money::dollars((int) round(array_sum($nets) / count($nets)))),
            'average_gross_percent' => $grossPct === [] ? self::NA : self::percent(array_sum($grossPct) / count($grossPct)).'%',
            'notes' => $notes,
        ];
    }

    private static function checks(array $index, array $comps, array $appraised, ?int $supported, bool $outsideRange, array $rent, array $condition): array
    {
        return [
            ['label' => 'Appraised value reported', 'result' => $appraised['minor'] === null ? 'Not reported' : 'Reported', 'tone' => $appraised['minor'] === null ? 'amber' : 'green'],
            ['label' => 'Comparable sales structured', 'result' => $comps === [] ? 'Not reported' : count($comps).' comps', 'tone' => $comps === [] ? 'amber' : 'green'],
            ['label' => 'Supported As-Is from appraisal comps', 'result' => $supported === null ? 'N/A' : self::moneyDisplay(Money::dollars($supported)), 'tone' => $supported === null ? 'grey' : 'blue'],
            ['label' => 'Appraised value inside comparable range', 'result' => $supported === null ? 'N/A' : ($outsideRange ? 'Outside range' : 'Inside range'), 'tone' => $supported === null ? 'grey' : ($outsideRange ? 'red' : 'green')],
            ['label' => 'Condition rating reported', 'result' => $condition['value'] === null ? 'Not reported' : 'Reported', 'tone' => $condition['value'] === null ? 'amber' : 'green'],
            ['label' => 'Market rent reported', 'result' => $rent['minor'] === null ? 'Not reported' : self::moneyDisplay($rent['decimal']), 'tone' => $rent['minor'] === null ? 'grey' : 'green'],
            ['label' => 'Signature presence', 'result' => self::textField($index, ['signature_presence'])['value'] === null ? 'Not reported' : 'Reported', 'tone' => self::textField($index, ['signature_presence'])['value'] === null ? 'amber' : 'green'],
            ['label' => 'Reconciliation narrative', 'result' => self::textField($index, ['reconciliation'])['value'] === null ? 'Not reported' : 'Reported', 'tone' => self::textField($index, ['reconciliation'])['value'] === null ? 'amber' : 'green'],
        ];
    }

    private static function actions(array $flags, array $context, array $rent): array
    {
        $actions = [];
        foreach ($flags as $flag) {
            if (in_array($flag['severity'], ['high', 'medium'], true)) {
                $actions[] = $flag['action'];
            }
        }
        if (($context['loan_occupancy'] ?? '') === 'investment' && $rent['minor'] !== null) {
            $actions[] = 'Compare extracted market rent with lease, rent roll, and the selected qualifying rent before DSCR is confirmed.';
        }
        $actions[] = 'Verify Against Program Guidelines. This review does not clear conditions or approve the loan.';

        return array_values(array_unique($actions));
    }

    private static function flag(string $severity, string $title, string $detail, string $action): array
    {
        return ['severity' => $severity, 'title' => $title, 'detail' => $detail, 'action' => $action];
    }

    private static function metricMoney(array $field, string $source): array
    {
        if (($field['minor'] ?? null) === null) {
            return ['display' => self::NOT_REPORTED, 'source' => $source === self::NOT_REPORTED ? self::NOT_REPORTED : $source, 'minor' => null, 'decimal' => null];
        }

        return ['display' => self::moneyDisplay($field['decimal']), 'source' => $source, 'minor' => $field['minor'], 'decimal' => $field['decimal']];
    }

    private static function metricMinor(?int $minor, string $source): array
    {
        if ($minor === null) {
            return ['display' => self::NOT_REPORTED, 'source' => $source, 'minor' => null, 'decimal' => null];
        }
        $decimal = Money::dollars($minor);

        return ['display' => self::moneyDisplay($decimal), 'source' => $source, 'minor' => $minor, 'decimal' => $decimal];
    }

    private static function display(array $field): string
    {
        return self::displayValue($field['value'] ?? null);
    }

    private static function displayValue(mixed $value): string
    {
        if ($value === null) {
            return self::NOT_REPORTED;
        }
        $text = trim((string) $value);

        return $text === '' || strtolower($text) === 'unknown' ? self::NOT_REPORTED : $text;
    }

    private static function gridValue(mixed $value): string
    {
        $text = self::displayValue($value);

        return $text === self::NOT_REPORTED ? self::NA : $text;
    }

    public static function decimal(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $s = trim($raw);
        $s = str_replace([',', '$', ' '], '', $s);
        if (preg_match('/\((.*)\)/', $s, $m)) {
            $s = '-'.$m[1];
        }
        if (! preg_match('/^-?\d{1,12}(?:\.\d{1,4})?$/', $s)) {
            if (preg_match('/-?\d{1,3}(?:,\d{3})+(?:\.\d+)?|-?\d+(?:\.\d+)?/', str_replace(['$', ' '], '', $raw), $m)) {
                return self::decimal($m[0]);
            }

            return null;
        }
        if (str_contains($s, '.')) {
            [$i, $d] = explode('.', $s, 2);
            $s = $i.'.'.substr(str_pad($d, 2, '0'), 0, 2);
        } else {
            $s .= '.00';
        }

        return $s;
    }

    private static function minor(string $decimal): int
    {
        return Money::minor($decimal);
    }

    private static function moneyDisplay(string $decimal): string
    {
        $neg = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$int, $frac] = array_pad(explode('.', $decimal, 2), 2, '00');

        return ($neg ? '-' : '').'$'.number_format((int) $int).'.'.str_pad(substr($frac, 0, 2), 2, '0');
    }

    private static function medianMinor(array $values): int
    {
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 ? $values[$mid] : (int) round(($values[$mid - 1] + $values[$mid]) / 2);
    }

    private static function averageMinor(array $values): int
    {
        return (int) round(array_sum($values) / count($values));
    }

    private static function percent(float $value): string
    {
        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }
}
