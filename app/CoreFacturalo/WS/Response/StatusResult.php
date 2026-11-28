<?php

namespace App\CoreFacturalo\WS\Response;

/**
 * Class StatusResult.
 */
class StatusResult extends BillResult
{
    /**
     * StatusCode enviado por Sunat.
     *
     * 0 = Procesó correctamente
     * 98 = En proceso
     * 99 = Proceso con errores
     *
     * @var string
     */
    protected $code;

    /**
     * @return string
     */
    public function getCode()
    {
        return $this->code;
    }

    /**
     * @param string $code
     *
     * @return $this
     */
    public function setCode($code)
    {
        $this->code = $code;

        return $this;
    }

    /**
     * SUNAT answered 98: the ticket is still being processed.
     *
     * @var bool
     */
    protected $pending = false;

    /**
     * SUNAT (or the network) could not answer the query: nothing is known about the ticket.
     *
     * @var bool
     */
    protected $temporary = false;

    public function isPending()
    {
        return $this->pending;
    }

    public function setPending($pending)
    {
        $this->pending = (bool) $pending;

        return $this;
    }

    public function isTemporary()
    {
        return $this->temporary;
    }

    public function setTemporary($temporary)
    {
        $this->temporary = (bool) $temporary;

        return $this;
    }
}
