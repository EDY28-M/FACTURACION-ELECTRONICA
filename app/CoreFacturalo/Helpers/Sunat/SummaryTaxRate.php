<?php

namespace App\CoreFacturalo\Helpers\Sunat;

use Illuminate\Support\Facades\Log;

/**
 * Rate of the IGV (tax scheme 1000) reported in a daily summary (RC) line.
 *
 * SUNAT answers 2992 ("Tasa del tributo faltante para codigo 1000") when the line has no
 * cbc:Percent. The rate is read from what was stored when the receipt was issued (the
 * percentage_igv of each item), never from the current business configuration:
 *  - taxed items (affectation 10) all with the same rate: that rate;
 *  - taxed items with different rates (only possible with the reduced regime and items marked
 *    as general rate): the effective rate of the receipt, total_igv / total_taxed;
 *  - no taxed items (exonerated, unaffected, free): the rate stored in its items;
 *  - nothing to derive it from: null, so the tag is omitted and SUNAT rejects it visibly
 *    instead of receiving an invented rate.
 */
class SummaryTaxRate
{
    /**
     * @param  mixed  $document  receipt (Document or any object with items, total_igv and total_taxed)
     * @return string|null       rate with two decimals, e.g. "18.00", or null when it cannot be derived
     */
    public static function igv($document)
    {
        $rows = self::rows($document->items ?? []);

        $taxed = [];
        $stored = [];
        foreach ($rows as $row) {
            $rate = isset($row['percentage_igv']) && is_numeric($row['percentage_igv']) ? round((float) $row['percentage_igv'], 2) : null;
            if ($rate === null || $rate <= 0) {
                continue;
            }
            $stored[] = $rate;
            if ((string) ($row['affectation_igv_type_id'] ?? '') === '10') {
                $taxed[] = $rate;
            }
        }

        $distinct = array_values(array_unique($taxed));
        if (count($distinct) === 1) {
            return self::format($distinct[0]);
        }

        if (count($distinct) > 1) {
            $base = (float) ($document->total_taxed ?? 0);
            $igv = (float) ($document->total_igv ?? 0);
            if ($base > 0 && $igv > 0) {
                return self::format(round($igv / $base * 100, 2));
            }
        }

        if (count($taxed) === 0 && count($stored) > 0) {
            return self::format(max($stored));
        }

        Log::warning('Summary line without IGV rate: the receipt has no item with percentage_igv', [
            'document' => ($document->series ?? '') . '-' . ($document->number ?? ''),
        ]);

        return null;
    }

    private static function rows($items)
    {
        $rows = [];
        foreach ($items as $row) {
            if (is_object($row) && method_exists($row, 'toArray')) {
                $row = $row->toArray();
            }
            $rows[] = (array) $row;
        }

        return $rows;
    }

    private static function format($rate)
    {
        return number_format((float) $rate, 2, '.', '');
    }
}
