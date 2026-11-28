<?php

namespace App\CoreFacturalo\WS\Services;

use App\CoreFacturalo\WS\Response\Error;
use App\CoreFacturalo\WS\Response\StatusResult;

/**
 * Class ExtService.
 */
class ExtService extends BaseSunat
{
    /**
     * @param string $ticket
     *
     * @return StatusResult
     */

    private $customStatusCode;

    public function getStatus($ticket)
    {
        $client = $this->getClient();
        $result = new StatusResult();

        try {
            $params = [
                'ticket' => $ticket,
            ];
            $response = $client->call('getStatus', ['parameters' => $params]);
            $status = $response->status;
            $code = $status->statusCode;
            $this->setCustomStatusCode($code);

            $result->setCode($code);

            if ($this->isPending($code)) {
                $result->setPending(true);
                $result->setError($this->getCustomError($code));

                return $result;
            }

            if ($this->isProcessed($code)) {
                $cdrZip = $status->content;
                $result
                    ->setSuccess(true)
                    ->setCdrResponse($this->extractResponse($cdrZip))
                    ->setCdrZip($cdrZip);

                $code = $result->getCdrResponse()->getCode();
            }

            if ($this->isExceptionCode($code)) {
                $this->loadErrorByCode($result, $code);
            }
        } catch (\SoapFault $e) {
            $result->setError($this->getErrorFromFault($e));
            $result->setTemporary(self::isTemporaryFault($e));
        }

        return $result;
    }

    /**
     * A fault of the service itself (soap-env:Server.*, e.g. "Failed to establish a backside
     * connection") or of the transport (timeout, connection refused: faultcode HTTP) says nothing
     * about the ticket. Client.* faults answer about the request (invalid ticket, credentials).
     *
     * @param \SoapFault $fault
     *
     * @return bool
     */
    public static function isTemporaryFault(\SoapFault $fault)
    {
        $code = (string) $fault->faultcode;
        $colon = strrpos($code, ':');
        $code = $colon === false ? $code : substr($code, $colon + 1);

        return strcasecmp($code, 'HTTP') === 0 || preg_match('/^Server(\.|$)/i', $code) === 1;
    }

    /**
     * @param string $code
     * @return Error
     */
    private function getCustomError($code)
    {
        $error = new Error();
        $error->setCode($code)
            ->setMessage('El procesamiento del comprobante aún no ha terminado');

        return $error;
    }

    private function isProcessed($code)
    {
        return '0' == $code || '99' == $code;
    }

    private function isPending($code)
    {
        return '98' == $code;
    }
    
    //custom
    public function setCustomStatusCode($code)
    {
        $this->customStatusCode = $code;
    }

    public function getCustomStatusCode()
    {
        return (int) $this->customStatusCode;
    }

}
