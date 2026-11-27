<?php

declare(strict_types=1);

namespace VeraTag\Contao\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;

final class VeraTagSchemaMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function shouldRun(): bool
    {
        $schema = $this->db->createSchemaManager();
        foreach (self::tableNames() as $name) {
            if (!$schema->tablesExist([$name])) {
                return true;
            }
        }
        return false;
    }

    public function run(): MigrationResult
    {
        $schema = new Schema();
        $settings = $schema->createTable('tl_veratag_settings');
        $settings->addColumn('setting_key', 'string', ['length' => 191]);
        $settings->addColumn('value_json', 'text', ['notnull' => false, 'length' => 4294967295]);
        $settings->addColumn('encrypted_value', 'blob', ['notnull' => false]);
        $settings->addColumn('updated_at', 'datetime_immutable');
        $settings->setPrimaryKey(['setting_key']);
        $batch = $schema->createTable('tl_veratag_pull_batch');
        $batch->addColumn('id', 'bigint', ['autoincrement' => true]);
        $batch->addColumn('fetched_at', 'datetime_immutable');
        $batch->addColumn('registered_count', 'integer');
        $batch->addColumn('configured_count', 'integer');
        $batch->addColumn('unconfigured_count', 'integer');
        $batch->addColumn('status', 'string', ['length' => 16]);
        $batch->setPrimaryKey(['id']);
        $attempt = $schema->createTable('tl_veratag_pull_attempt');
        $attempt->addColumn('id', 'bigint', ['autoincrement' => true]);
        $attempt->addColumn('started_at', 'datetime_immutable');
        $attempt->addColumn('finished_at', 'datetime_immutable');
        $attempt->addColumn('http_code', 'integer');
        $attempt->addColumn('http_status_text', 'string', ['length' => 255]);
        $attempt->addColumn('status_source', 'string', ['length' => 64]);
        $attempt->addColumn('ok', 'boolean');
        $attempt->addColumn('message', 'text');
        $attempt->addColumn('received_count', 'integer', ['notnull' => false]);
        $attempt->addColumn('batch_id', 'bigint', ['notnull' => false]);
        $attempt->setPrimaryKey(['id']);
        $page = $schema->createTable('tl_veratag_page');
        $page->addColumn('id', 'bigint', ['autoincrement' => true]);
        $page->addColumn('page_url', 'text', ['length' => 4294967295]);
        $page->addColumn('page_url_hash', 'string', ['length' => 64, 'fixed' => true]);
        $page->addColumn('batch_id', 'bigint', ['notnull' => false]);
        $page->setPrimaryKey(['id']);
        $page->addUniqueIndex(['page_url_hash']);
        $content = $schema->createTable('tl_veratag_content');
        $content->addColumn('id', 'bigint', ['autoincrement' => true]);
        $content->addColumn('page_id', 'bigint');
        $content->addColumn('content_id', 'text', ['length' => 4294967295]);
        $content->addColumn('content_id_hash', 'string', ['length' => 64, 'fixed' => true]);
        $content->addColumn('content_type', 'string', ['length' => 64]);
        $content->addColumn('html_tag', 'string', ['length' => 64]);
        $content->addColumn('display_json', 'json');
        $content->addColumn('should_disclose', 'boolean', ['notnull' => false]);
        $content->addColumn('disclosure_type', 'string', ['length' => 255, 'notnull' => false]);
        $content->addColumn('configuration_ref', 'string', ['length' => 255, 'notnull' => false]);
        $content->setPrimaryKey(['id']);
        $content->addUniqueIndex(['page_id', 'content_id_hash']);
        $content->addIndex(['content_type']);
        $content->addIndex(['disclosure_type']);
        $content->addIndex(['configuration_ref']);
        $issue = $schema->createTable('tl_veratag_content_issue');
        $issue->addColumn('id', 'bigint', ['autoincrement' => true]);
        $issue->addColumn('content_id', 'bigint');
        $issue->addColumn('source_issue_id', 'bigint', ['notnull' => false]);
        $issue->addColumn('reason', 'string', ['length' => 255]);
        $issue->addColumn('impact', 'string', ['length' => 64]);
        $issue->addColumn('message', 'text');
        $issue->addColumn('detected_at', 'datetime_immutable', ['notnull' => false]);
        $issue->setPrimaryKey(['id']);
        $issue->addIndex(['content_id']);
        $issue->addIndex(['impact']);
        $config = $schema->createTable('tl_veratag_configuration');
        $config->addColumn('ref', 'string', ['length' => 255]);
        $config->addColumn('name', 'string', ['length' => 255]);
        $config->addColumn('placement_refs_json', 'json');
        $config->addColumn('slots_json', 'json');
        $config->addColumn('issues_json', 'json');
        $config->setPrimaryKey(['ref']);
        $placement = $schema->createTable('tl_veratag_placement');
        $placement->addColumn('ref', 'string', ['length' => 255]);
        $placement->addColumn('name', 'string', ['length' => 255]);
        $placement->addColumn('schema_name', 'string', ['length' => 255]);
        $placement->addColumn('schema_version', 'string', ['length' => 64]);
        $placement->addColumn('params_json', 'json');
        $placement->addColumn('slot_bindings_json', 'json');
        $placement->addColumn('render_file', 'string', ['length' => 255]);
        $placement->addColumn('render_version', 'string', ['length' => 64]);
        $placement->addColumn('issues_json', 'json');
        $placement->setPrimaryKey(['ref']);
        $template = $schema->createTable('tl_veratag_text_template');
        $template->addColumn('ref', 'string', ['length' => 255]);
        $template->addColumn('name', 'string', ['length' => 255]);
        $template->addColumn('texts_json', 'json');
        $template->addColumn('issues_json', 'json');
        $template->setPrimaryKey(['ref']);
        $renderer = $schema->createTable('tl_veratag_renderer');
        $renderer->addColumn('file_name', 'string', ['length' => 255]);
        $renderer->addColumn('required_version', 'string', ['length' => 64]);
        $renderer->addColumn('cached_version', 'string', ['length' => 64, 'notnull' => false]);
        $renderer->addColumn('relative_path', 'string', ['length' => 255, 'notnull' => false]);
        $renderer->addColumn('size_bytes', 'bigint', ['notnull' => false]);
        $renderer->addColumn('sha256', 'string', ['length' => 64, 'notnull' => false]);
        $renderer->addColumn('modified_at', 'datetime_immutable', ['notnull' => false]);
        $renderer->setPrimaryKey(['file_name']);
        $status = $schema->createTable('tl_veratag_renderer_status');
        $status->addColumn('file_name', 'string', ['length' => 255]);
        $status->addColumn('last_fetch_at', 'datetime_immutable', ['notnull' => false]);
        $status->addColumn('last_fetch_ok', 'boolean', ['notnull' => false]);
        $status->addColumn('last_error_message', 'text', ['notnull' => false]);
        $status->addColumn('http_status', 'integer', ['notnull' => false]);
        $status->setPrimaryKey(['file_name']);
        $push = $schema->createTable('tl_veratag_push_log');
        $push->addColumn('id', 'bigint', ['autoincrement' => true]);
        $push->addColumn('received_at', 'datetime_immutable');
        $push->addColumn('instruction', 'string', ['length' => 64]);
        $push->addColumn('ref', 'text', ['length' => 4294967295, 'notnull' => false]);
        $push->addColumn('applied_successfully', 'boolean');
        $push->addColumn('error_message', 'text', ['notnull' => false]);
        $push->setPrimaryKey(['id']);
        $lease = $schema->createTable('tl_veratag_job_lease');
        $lease->addColumn('job_name', 'string', ['length' => 64]);
        $lease->addColumn('holder_id', 'string', ['length' => 36]);
        $lease->addColumn('lease_expires_at', 'datetime_immutable');
        $lease->addColumn('last_started_at', 'datetime_immutable');
        $lease->addColumn('last_finished_at', 'datetime_immutable', ['notnull' => false]);
        $lease->setPrimaryKey(['job_name']);

        $platform = $this->db->getDatabasePlatform();
        $schemaManager = $this->db->createSchemaManager();
        $created = 0;
        foreach ($schema->getTables() as $table) {
            if ($schemaManager->tablesExist([$table->getName()])) {
                continue;
            }
            foreach ($platform->getCreateTableSQL($table) as $sql) {
                $this->db->executeStatement($sql);
            }
            ++$created;
        }
        return $this->createResult(true, 'Created ' . $created . ' vera[tag] tables.');
    }

    /** @return list<string> */
    private static function tableNames(): array
    {
        return ['tl_veratag_settings', 'tl_veratag_pull_batch', 'tl_veratag_pull_attempt', 'tl_veratag_page', 'tl_veratag_content',
            'tl_veratag_content_issue', 'tl_veratag_configuration', 'tl_veratag_placement', 'tl_veratag_text_template',
            'tl_veratag_renderer', 'tl_veratag_renderer_status', 'tl_veratag_push_log', 'tl_veratag_job_lease'];
    }
}
