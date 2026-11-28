<?php

namespace App\CoreFacturalo\Requests\Inputs;

use App\Models\Tenant\Document;
use App\Models\Tenant\Series;
use Carbon\Carbon;
use Exception;
use Modules\Document\Models\SeriesConfiguration;

class Functions
{
    /**
     * Next correlative for a series.
     *
     * Inside a transaction the series row is locked first (released on commit/rollback), so two
     * concurrent sales of the same series are serialized and the second one sees the first one's
     * number. The last number is then read with a locking (current) read: a plain SELECT would
     * use the transaction snapshot taken earlier and could still miss the other sale.
     * The unique index documents_fiscal_key_unique is the last line of defence.
     */
    public static function newNumber($soap_type_id, $document_type_id, $series, $number, $model)
    {

        if ($number === '#') {

            $inTransaction = (new $model)->getConnection()->transactionLevel() > 0;

            if ($inTransaction) {
                Series::where('number', $series)
                    ->where('document_type_id', $document_type_id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
            }

            // Only the number is needed: no eager loaded relations (they would be read for nothing).
            $query = $model::select('number')
                                    ->setEagerLoads([])
                                    ->where('soap_type_id', $soap_type_id)
                                    ->where('document_type_id', $document_type_id)
                                    ->where('series', $series)
                                    ->orderBy('number', 'desc');

            if ($inTransaction) {
                $query->lockForUpdate();
            }

            $document = $query->first();

            if($document){

                return (int)$document->number+1;

            }else{

                $series_configuration = SeriesConfiguration::where([['document_type_id',$document_type_id],['series',$series]])->first();
                return ($series_configuration) ? (int) $series_configuration->number:1;

            }

        }
        
        return $number;

        // if ($number === '#') {
        //     $document = $model::select('number')
        //                         ->where('soap_type_id', $soap_type_id)
        //                         ->where('document_type_id', $document_type_id)
        //                         ->where('series', $series)
        //                         ->orderBy('number', 'desc')
        //                         ->first();
        //     return ($document)?(int)$document->number+1:1;
        // }
        // return $number;
    }

    /**
     * Idempotency key of a sale attempt (POS / API). Anything that is not a short token is ignored.
     */
    public static function idempotencyKey($inputs)
    {
        $key = $inputs['idempotency_key'] ?? null;

        if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{16,64}$/', $key)) {
            return null;
        }

        return $key;
    }

    public static function filename($company, $document_type_id, $series, $number)
    {
        return join('-', [$company->number, $document_type_id, $series, $number]);
    }

    public static function validateUniqueDocument($soap_type_id, $document_type_id, $series, $number, $model)
    {
        $document = $model::where('soap_type_id', $soap_type_id)
                        ->where('document_type_id', $document_type_id)
                        ->where('series', $series)
                        ->where('number', $number)
                        ->first();
        if($document) {
            throw new Exception("El documento: {$document_type_id} {$series}-{$number} ya se encuentra registrado.");
        }
    }

    public static function identifier($soap_type_id, $date_of_issue, $model)
    {
        $documents = $model::where('soap_type_id', $soap_type_id)
                        ->where('date_of_issue', $date_of_issue)
                        ->get();
        $numeration = count($documents) + 1;
        $path = explode('\\', $model);
        switch (array_pop($path)) {
            case 'Voided':
                $prefix = 'RA';
                break;
            default:
                $prefix = 'RC';
                break;
        }

        return join('-', [$prefix, Carbon::parse($date_of_issue)->format('Ymd'), $numeration]);
    }

    public static function valueKeyInArray($inputs, $key, $default = null)
    {
        if(array_key_exists($key, $inputs)) {
            if(!is_null($inputs[$key])) {
                return $inputs[$key];
            }
        }
        return $default;
    }
}