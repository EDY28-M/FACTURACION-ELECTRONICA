<?php

namespace Tests\Unit;

use App\CoreFacturalo\Facturalo;
use App\CoreFacturalo\WS\Services\ExtService;
use ReflectionClass;
use SoapFault;
use stdClass;
use Tests\TestCase;

/**
 * Query of a summary (RC) / voided (RA) ticket: a temporary failure or a ticket still in process
 * must leave the ticket and the document state untouched; only a real answer changes them.
 * In-memory fake SOAP client: nothing is sent to SUNAT.
 */
class TicketStatusTest extends TestCase
{
    public function testServiceAndTransportFaultsAreTemporaryButRequestFaultsAreNot()
    {
        foreach (['soap-env:Server.200', 'soap-env:Server', 'SOAP-ENV:Server.0109', 'HTTP'] as $code) {
            $this->assertTrue(ExtService::isTemporaryFault(new SoapFault($code, 'x')), $code);
        }
        foreach (['soap-env:Client.0152', 'soap-env:Client.0111', 'Client'] as $code) {
            $this->assertFalse(ExtService::isTemporaryFault(new SoapFault($code, 'x')), $code);
        }
    }

    public function testBackendConnectionFaultIsReportedAsTemporary()
    {
        $result = $this->query($this->fault('soap-env:Server.200', 'Failed to establish a backside connection'));

        $this->assertFalse($result->isSuccess());
        $this->assertTrue($result->isTemporary());
        $this->assertFalse($result->isPending());
    }

    public function testStatusCode98IsPendingNotAnError()
    {
        $result = $this->query($this->answer('98'));

        $this->assertFalse($result->isSuccess());
        $this->assertTrue($result->isPending());
        $this->assertFalse($result->isTemporary());
    }

    public function testInvalidTicketStaysAnError()
    {
        $result = $this->query($this->fault('soap-env:Client.0152', 'El ticket no existe'));

        $this->assertFalse($result->isSuccess());
        $this->assertFalse($result->isTemporary());
        $this->assertFalse($result->isPending());
    }

    public function testTemporaryFailureKeepsTicketAndStateAndDoesNotThrow()
    {
        $document = new SpyDocument();
        $facturalo = $this->facturalo($this->fault('soap-env:Server.200', 'Failed to establish a backside connection'), $document);

        $facturalo->statusSummary('1795665254180');

        $response = $facturalo->getResponse();
        $this->assertTrue($response['pending']);
        $this->assertTrue($response['temporary']);
        $this->assertNull($response['status_code']);
        $this->assertSame('1795665254180', $response['ticket']);
        $this->assertStringContainsString('vuelva a consultar', $response['description']);
        $this->assertSame([], $document->updates, 'ticket and state must not change');
    }

    public function testTicketInProcessKeepsTicketAndState()
    {
        $document = new SpyDocument();
        $facturalo = $this->facturalo($this->answer('98'), $document);

        $facturalo->statusSummary('1795665254180');

        $response = $facturalo->getResponse();
        $this->assertTrue($response['pending']);
        $this->assertFalse($response['temporary']);
        $this->assertSame(98, $response['status_code']);
        $this->assertSame([], $document->updates);
    }

    public function testRealErrorsStillThrow()
    {
        $facturalo = $this->facturalo($this->fault('soap-env:Client.0152', 'El ticket no existe'), new SpyDocument());

        $this->expectException(\Exception::class);
        $facturalo->statusSummary('1');
    }

    private function query($client)
    {
        $service = new ExtService();
        $service->setClient($client);

        return $service->getStatus('1795665254180');
    }

    private function facturalo($client, $document)
    {
        $facturalo = (new ReflectionClass(Facturalo::class))->newInstanceWithoutConstructor();
        foreach (['wsClient' => $client, 'document' => $document, 'company' => new stdClass(), 'type' => 'summary'] as $name => $value) {
            $property = new \ReflectionProperty(Facturalo::class, $name);
            $property->setAccessible(true);
            $property->setValue($facturalo, $value);
        }

        return $facturalo;
    }

    private function fault($code, $message)
    {
        return new class($code, $message) {
            private $code;
            private $message;

            public function __construct($code, $message)
            {
                $this->code = $code;
                $this->message = $message;
            }

            public function call($function, $arguments)
            {
                throw new SoapFault($this->code, $this->message);
            }
        };
    }

    private function answer($statusCode)
    {
        return new class($statusCode) {
            private $statusCode;

            public function __construct($statusCode)
            {
                $this->statusCode = $statusCode;
            }

            public function call($function, $arguments)
            {
                $response = new stdClass();
                $response->status = new stdClass();
                $response->status->statusCode = $this->statusCode;

                return $response;
            }
        };
    }
}

class SpyDocument
{
    public $updates = [];

    public function update(array $attributes)
    {
        $this->updates[] = $attributes;
    }
}
