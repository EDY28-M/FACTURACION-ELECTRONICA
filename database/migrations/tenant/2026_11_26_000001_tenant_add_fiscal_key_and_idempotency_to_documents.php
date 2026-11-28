<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * SUNAT fiscal key + POS idempotency for documents.
 *
 * - documents.idempotency_key: one key per sale attempt coming from the POS / API. A retry with the
 *   same key returns the document already issued instead of creating another one.
 * - documents_fiscal_key_unique (soap_type_id, document_type_id, series, number): the database can no
 *   longer store two documents with the same fiscal number. If a tenant already has duplicated
 *   numbers the index is NOT created (nothing is renumbered, issued documents are never touched);
 *   a warning is logged and the migration can be run again once the duplicates are reviewed.
 */
class TenantAddFiscalKeyAndIdempotencyToDocuments extends Migration
{
    private const FISCAL_INDEX = 'documents_fiscal_key_unique';
    private const IDEMPOTENCY_INDEX = 'documents_idempotency_key_unique';

    public function up()
    {
        $conn = DB::connection('tenant');
        $schema = Schema::connection('tenant');

        if (!$schema->hasTable('documents')) {
            return;
        }

        if (!$schema->hasColumn('documents', 'idempotency_key')) {
            $schema->table('documents', function ($table) {
                $table->string('idempotency_key', 64)->nullable()->after('external_id');
            });
        }

        if (!$this->indexExists($conn, self::IDEMPOTENCY_INDEX)) {
            // NULLs are allowed many times in a unique index: only documents with a key are constrained.
            $conn->statement('ALTER TABLE `documents` ADD UNIQUE INDEX `' . self::IDEMPOTENCY_INDEX . '` (`idempotency_key`)');
        }

        if ($this->indexExists($conn, self::FISCAL_INDEX)) {
            return;
        }

        $duplicates = $conn->select(
            'SELECT soap_type_id, document_type_id, series, number, COUNT(*) AS total
             FROM documents
             GROUP BY soap_type_id, document_type_id, series, number
             HAVING COUNT(*) > 1'
        );

        if (count($duplicates) > 0) {
            $list = collect($duplicates)->map(function ($row) {
                return "{$row->document_type_id} {$row->series}-{$row->number} (soap {$row->soap_type_id}) x{$row->total}";
            })->implode('; ');
            $message = 'documents_fiscal_key_unique NOT created, duplicated fiscal numbers must be reviewed first: ' . $list;
            Log::warning($message);
            echo $message . PHP_EOL;

            return;
        }

        $conn->statement(
            'ALTER TABLE `documents` ADD UNIQUE INDEX `' . self::FISCAL_INDEX . '` (`soap_type_id`, `document_type_id`, `series`, `number`)'
        );
    }

    public function down()
    {
        $conn = DB::connection('tenant');

        foreach ([self::FISCAL_INDEX, self::IDEMPOTENCY_INDEX] as $index) {
            if ($this->indexExists($conn, $index)) {
                $conn->statement("ALTER TABLE `documents` DROP INDEX `{$index}`");
            }
        }

        if (Schema::connection('tenant')->hasColumn('documents', 'idempotency_key')) {
            Schema::connection('tenant')->table('documents', function ($table) {
                $table->dropColumn('idempotency_key');
            });
        }
    }

    private function indexExists($conn, string $name): bool
    {
        return (bool) $conn->selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [$conn->getDatabaseName(), 'documents', $name]
        );
    }
}
