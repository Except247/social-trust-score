<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Events\EmbeddingsGenerated;
use Laravel\Ai\Events\GeneratingEmbeddings;

final class Profile
{
    private array $marks = [];
    private array $sql = [];
    private bool $active = false;

    public function __construct()
    {
        DB::connection()->beforeStartingTransaction(fn () => $this->mark('tx_start'));
        foreach ([
            GeneratingEmbeddings::class => 'gateway_start',
            EmbeddingsGenerated::class => 'gateway_end',
            TransactionBeginning::class => 'begin_done',
            TransactionCommitting::class => 'commit_start',
            TransactionCommitted::class => 'tx_end',
            TransactionRolledBack::class => 'tx_end',
        ] as $event => $name) {
            Event::listen($event, fn () => $this->mark($name));
        }

        DB::listen(function (QueryExecuted $query): void {
            if ($this->active) {
                // Classify after register() returns. Never export SQL strings or bindings.
                $this->sql[] = [hrtime(true), $query->sql, $query->time];
            }
        });
    }

    private function mark(string $name): void
    {
        if ($this->active) {
            // firstOrCreate can open nested transactions for inserts.
            // Keep the first BEGIN and the last COMMIT/ROLLBACK.
            if ($name === 'tx_start') {
                $this->marks['tx_count'] = ($this->marks['tx_count'] ?? 0) + 1;
            }
            if ($name === 'tx_end') {
                $this->marks[$name] = hrtime(true);
            } else {
                $this->marks[$name] ??= hrtime(true);
            }
        }
    }

    public function start(): void
    {
        $this->marks = $this->sql = [];
        $this->active = true;
    }

    public function finish(int $start): array
    {
        $this->active = false;
        $marks = $this->marks;
        $result = ['sql_count' => count($this->sql), 'sql_ms' => 0.0];
        foreach (['version', 'subject', 'similarity', 'insert', 'digest', 'occurrence', 'other'] as $group) {
            $result[$group.'_sql_ms'] = 0.0;
            $result[$group.'_queries'] = 0;
        }
        foreach ($this->sql as [$end, $sql, $ms]) {
            $group = match (true) {
                str_contains($sql, '"social_post_versions"') => 'version',
                str_contains($sql, '"subjects"') => 'subject',
                str_contains($sql, '"claim_occurrences"') => 'occurrence',
                str_starts_with(ltrim($sql), 'INSERT INTO claims ') => 'insert',
                str_contains($sql, 'digest(') => 'digest',
                str_contains($sql, '<=>') => 'similarity',
                default => 'other',
            };
            $result['sql_ms'] += $ms;
            $result[$group.'_sql_ms'] += $ms;
            $result[$group.'_queries']++;
            if ($group === 'version' && isset($marks['version'])) {
                $marks['recheck'] = $end;
            } else {
                $marks[$group] = $end;
            }
        }
        $result['nested_transactions'] = max(0, ($marks['tx_count'] ?? 0) - 1);
        $marks['start'] = $start;
        $marks['recheck'] ??= $marks['begin_done'] ?? null;
        $marks['similarity'] ??= $marks['subject'] ?? null;
        $marks['resolution'] = $marks['digest'] ?? $marks['insert'] ?? $marks['similarity'] ?? null;
        foreach ([
            'version_phase' => ['start', 'version'],
            'embedding_phase' => ['version', 'tx_start'],
            'fake_gateway' => ['gateway_start', 'gateway_end'],
            'transaction' => ['tx_start', 'tx_end'],
            'begin' => ['tx_start', 'begin_done'],
            'recheck_phase' => ['begin_done', 'recheck'],
            'subject_phase' => ['recheck', 'subject'],
            'similarity_phase' => ['subject', 'similarity'],
            'resolution_phase' => ['similarity', 'resolution'],
            'occurrence_phase' => ['resolution', 'commit_start'],
            'commit' => ['commit_start', 'tx_end'],
        ] as $name => [$a, $b]) {
            $result[$name.'_ms'] = isset($marks[$a], $marks[$b]) ? ($marks[$b] - $marks[$a]) / 1e6 : null;
        }

        if (! isset($marks['gateway_start'])) {
            $result['fake_gateway_ms'] = 0.0;
            $result['embedding_phase_ms'] = 0.0;
        }

        return $result;
    }
}
