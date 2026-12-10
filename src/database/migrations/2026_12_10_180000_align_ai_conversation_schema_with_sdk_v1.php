<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Migrations\AiMigration;

return new class extends AiMigration
{
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());
        $messages = $this->lockEmptyHistory($connection);

        $connection->getSchemaBuilder()->table($messages, function (Blueprint $table): void {
            $table->longText('steps');
            $table->string('status', 25);

            $table->dropColumn(['tool_calls', 'tool_results', 'approval_state']);
            $table->dropIndex('participant_index');
            $table->index(['participant_type', 'participant_id', 'agent'], 'participant_index');
        });
    }

    public function down(): void
    {
        $connection = DB::connection($this->getConnection());
        $messages = $this->lockEmptyHistory($connection);

        $connection->getSchemaBuilder()->table($messages, function (Blueprint $table): void {
            $table->text('tool_calls');
            $table->text('tool_results');
            $table->text('approval_state')->nullable();

            $table->dropColumn(['steps', 'status']);
            $table->dropIndex('participant_index');
            $table->index(['participant_type', 'participant_id'], 'participant_index');
        });
    }

    private function lockEmptyHistory(Connection $connection): string
    {
        $conversations = config('ai.conversations.tables.conversations', 'agent_conversations');
        $messages = config('ai.conversations.tables.messages', 'agent_conversation_messages');
        $grammar = $connection->getQueryGrammar();

        if (! $connection->pretending()) {
            if ($connection->getDriverName() !== 'pgsql' || $connection->transactionLevel() === 0) {
                throw new LogicException('AI history schema changes require a PostgreSQL migration transaction.');
            }

            // The checks must see writes that committed while the table locks were being acquired.
            if ($connection->scalar('SHOW transaction_isolation') !== 'read committed') {
                throw new LogicException('AI history schema changes require PostgreSQL READ COMMITTED isolation.');
            }
        }

        $connection->statement(sprintf(
            'LOCK TABLE %s, %s IN ACCESS EXCLUSIVE MODE',
            $grammar->wrapTable($conversations),
            $grammar->wrapTable($messages),
        ));

        if ($connection->table($conversations)->exists() || $connection->table($messages)->exists()) {
            throw new RuntimeException('AI history schema change refused: conversation or message history exists. Preserve it before migrating or rolling back.');
        }

        return $messages;
    }
};
