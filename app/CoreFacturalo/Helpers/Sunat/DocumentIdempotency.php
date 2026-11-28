<?php

namespace App\CoreFacturalo\Helpers\Sunat;

use App\Models\Tenant\Document;
use Exception;
use Illuminate\Database\QueryException;

/**
 * A sale attempt is identified by the key the POS generated for it. If the answer is lost (double
 * click, timeout, reload) the retry carries the same key and gets the document already issued:
 * no second correlative, payment, cash entry or stock movement is created.
 */
class DocumentIdempotency
{
    const INDEX = 'documents_idempotency_key_unique';

    /**
     * Document already issued for this key, or null. A key reused for a different sale is refused.
     */
    public static function existing($key, $total)
    {
        if (!$key) {
            return null;
        }

        $document = Document::where('idempotency_key', $key)->first();

        if ($document && abs((float) $document->total - (float) $total) > 0.001) {
            throw new Exception('La clave de operación ya se usó en otra venta. Cierre y vuelva a iniciar la venta.');
        }

        return $document;
    }

    /**
     * True when the insert failed because another request already stored the same key (concurrent retry).
     */
    public static function isDuplicateKey(QueryException $e)
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062 && strpos($e->getMessage(), self::INDEX) !== false;
    }

    public static function replayResponse(Document $document)
    {
        $pending = $document->regularize_shipping ? (array) $document->response_regularize_shipping : [];
        $sent = in_array($document->state_type_id, ['03', '05', '07', '09'], true);

        return [
            'success' => true,
            'data' => [
                'id' => $document->id,
                'response' => array_merge([
                    'sent' => $sent,
                    'replayed' => true,
                    'number' => $document->number_full,
                    'state_type_id' => $document->state_type_id,
                ], $pending),
            ],
        ];
    }
}
