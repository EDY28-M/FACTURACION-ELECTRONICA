<?php

namespace Tests\Unit;

use App\CoreFacturalo\Helpers\Sunat\DocumentIdempotency;
use App\CoreFacturalo\Requests\Inputs\Functions;
use App\Models\Tenant\Document;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\TestCase;

class DocumentIdempotencyTest extends TestCase
{
    public function testOnlyShortTokensAreAcceptedAsKey()
    {
        $uuid = '7c43c09d-a803-4962-90c0-36240b5b6986';

        $this->assertSame($uuid, Functions::idempotencyKey(['idempotency_key' => $uuid]));
        $this->assertNull(Functions::idempotencyKey([]));
        $this->assertNull(Functions::idempotencyKey(['idempotency_key' => 'corta']));
        $this->assertNull(Functions::idempotencyKey(['idempotency_key' => str_repeat('a', 65)]));
        $this->assertNull(Functions::idempotencyKey(['idempotency_key' => "abc def'; DROP TABLE documents;--"]));
        $this->assertNull(Functions::idempotencyKey(['idempotency_key' => ['x']]));
    }

    public function testOnlyTheIdempotencyIndexCountsAsDuplicateKey()
    {
        $this->assertTrue(DocumentIdempotency::isDuplicateKey(
            $this->duplicate("Duplicate entry 'k' for key 'documents_idempotency_key_unique'")
        ));
        // A repeated fiscal number is a real conflict, not a retry.
        $this->assertFalse(DocumentIdempotency::isDuplicateKey(
            $this->duplicate("Duplicate entry '01-01-F001-1' for key 'documents_fiscal_key_unique'")
        ));
    }

    public function testReplayReturnsTheIssuedDocumentWithoutCreatingAnother()
    {
        $document = new Document();
        $document->forceFill(['id' => 41, 'state_type_id' => '05', 'series' => 'B001', 'number' => 7]);

        $response = DocumentIdempotency::replayResponse($document);

        $this->assertTrue($response['success']);
        $this->assertSame(41, $response['data']['id']);
        $this->assertTrue($response['data']['response']['sent']);
        $this->assertTrue($response['data']['response']['replayed']);
    }

    private function duplicate($message)
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = ['23000', 1062, $message];

        return new QueryException('tenant', 'insert into documents', [], $pdo);
    }
}
