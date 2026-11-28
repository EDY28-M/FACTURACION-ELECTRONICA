<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tenant\Voided;
use Illuminate\Support\Facades\DB;
use App\CoreFacturalo\Facturalo;
use Illuminate\Support\Facades\Log;


class ConsultVoidedDocumentsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'consult:voided-documents';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Consult all documents voided';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $result = app(\App\Http\Controllers\Tenant\VoidedController::class)->consultPendingVoided();

        Log::info("Consulta de documentos anulados: {$result['consulted']} consultada(s), {$result['pending']} pendiente(s), {$result['failed']} con error");


    }
}
