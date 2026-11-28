<?php

namespace Tests\Unit;

use App\CoreFacturalo\Helpers\Sunat\SummaryTaxRate;
use App\CoreFacturalo\Template;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Fluent;
use Tests\TestCase;

/**
 * Daily summary (RC): every line must carry the rate of the IGV (SUNAT error 2992 otherwise).
 * Renders the real template with in-memory data: no database and nothing is sent to SUNAT.
 */
class SummaryIgvRateTest extends TestCase
{
    public function testUniformGeneralRateIsReported()
    {
        $xml = $this->render($this->receipt([$this->item('10', 18)], 100, 18, 118));

        $this->assertSame(['18.00'], $this->igvPercents($xml));
    }

    public function testReducedRateOfTheDocumentIsReportedNotTheGeneralOne()
    {
        $xml = $this->render($this->receipt([$this->item('10', 10.5)], 100, 10.5, 110.5));

        $this->assertSame(['10.50'], $this->igvPercents($xml));
    }

    public function testMixedRatesReportTheEffectiveRateOfTheReceipt()
    {
        $items = [$this->item('10', 18), $this->item('10', 10.5)];

        $this->assertSame('14.25', SummaryTaxRate::igv($this->receipt($items, 200, 28.5, 228.5)));
    }

    public function testExoneratedReceiptKeepsTheRateStoredInItsItems()
    {
        $xml = $this->render($this->receipt([$this->item('20', 18)], 0, 0, 100, ['total_exonerated' => 100]));

        $this->assertSame(['18.00'], $this->igvPercents($xml));
    }

    public function testNoRateIsInventedWhenTheReceiptHasNoData()
    {
        $xml = $this->render($this->receipt([], 100, 18, 118));

        $this->assertSame([], $this->igvPercents($xml));
        $this->assertNull(SummaryTaxRate::igv($this->receipt([], 100, 18, 118)));
    }

    public function testPercentGoesBeforeTheTaxSchemeAsUblRequires()
    {
        $xml = $this->render($this->receipt([$this->item('10', 18)], 100, 18, 118));

        $dom = new DOMDocument();
        $dom->loadXML($xml);
        $xpath = $this->xpath($dom);
        $children = [];
        foreach ($xpath->query('//cac:TaxCategory[cac:TaxScheme/cbc:ID="1000"]')->item(0)->childNodes as $node) {
            if ($node->nodeType === XML_ELEMENT_NODE) {
                $children[] = $node->localName;
            }
        }

        $this->assertSame(['Percent', 'TaxScheme'], $children);
    }

    private function item($affectation, $percentage)
    {
        return new Fluent(['affectation_igv_type_id' => $affectation, 'percentage_igv' => $percentage]);
    }

    private function receipt(array $items, $taxed, $igv, $total, array $extra = [])
    {
        return new Fluent(array_merge([
            'document_type_id' => '03', 'series' => 'B001', 'number' => 1, 'currency_type_id' => 'PEN',
            'customer' => new Fluent(['identity_document_type_id' => '0', 'number' => '-']),
            'total' => $total, 'total_taxed' => $taxed, 'total_igv' => $igv,
            'total_exonerated' => 0, 'total_unaffected' => 0, 'total_exportation' => 0, 'total_free' => 0,
            'total_charges' => 0, 'total_ivap' => 0, 'total_isc' => 0, 'total_other_taxes' => 0, 'total_plastic_bag_taxes' => 0,
            'perception' => null, 'items' => $items,
        ], $extra));
    }

    private function render($receipt)
    {
        $summary = new Fluent([
            'identifier' => 'RC-20261126-1', 'date_of_reference' => Carbon::parse('2026-11-26'),
            'date_of_issue' => Carbon::parse('2026-11-26'), 'summary_status_type_id' => '1',
            'documents' => [new Fluent(['document' => $receipt])],
        ]);
        $company = new Fluent(['number' => '20000000001', 'name' => 'EMPRESA DE PRUEBA', 'trade_name' => 'EMPRESA DE PRUEBA']);

        return (new Template())->xml('summary', $company, $summary);
    }

    private function igvPercents($xml)
    {
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'The summary XML must be well formed');

        $values = [];
        foreach ($this->xpath($dom)->query('//cac:TaxCategory[cac:TaxScheme/cbc:ID="1000"]/cbc:Percent') as $node) {
            $values[] = $node->textContent;
        }

        return $values;
    }

    private function xpath(DOMDocument $dom)
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
        $xpath->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');

        return $xpath;
    }
}
