<?php

declare(strict_types=1);

use App\Data\Social\PostAnalysis\SocialClaimExtractedData;
use App\Models\Claim;
use App\Services\Social\Claim\ClaimRegistrationService;
use App\Services\Social\Subject\SubjectRegistrationService;
use Database\Seeders\SocialPlatformSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Embeddings;
use Tests\Support\Fixtures\SocialPostFixture;

function ensure(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

ensure(PHP_SAPI === 'cli' && $argc === 7 && getenv('APP_ENV') === 'benchmark', 'Use run.py');
[, $mode, $warmup, $iterations, $exact, $size, $kind] = $argv;
ensure(in_array($mode, ['plain', 'profile'], true) && in_array($exact, ['natural', 'conflict'], true), 'Invalid mode');
ensure(ctype_digit($warmup) && ctype_digit($iterations) && $iterations > 0, 'Invalid counts');
$iterations = (int) $iterations;
$warmup = (int) $warmup;
$size = (int) $size;
ensure(in_array($size, [1, 100], true) && in_array($kind, ['sparse', 'dense'], true), 'Invalid dataset');
$clock = hrtime(true);
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/Profile.php';
require __DIR__.'/Dataset.php';
$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
Http::preventStrayRequests();
$db = DB::connection();
$name = 'claims_bench_'.$mode;
ensure($app->environment('benchmark') && ! $app->configurationIsCached()
    && $db->getDriverName() === 'pgsql' && $db->getConfig('host') === 'l05-postgres'
    && ! $db->getConfig('url') && $db->getDatabaseName() === $name
    && $db->getConfig('username') === 'claims_bench', 'Unsafe configuration');
$identity = $db->selectOne("SELECT current_database() AS db, current_user AS role,
    current_setting('transaction_isolation') AS isolation, current_setting('server_version') AS pg,
    (SELECT extversion FROM pg_extension WHERE extname='vector') AS vector,
    current_setting('cluster_name') AS cluster, to_regclass('public.migrations') AS migrations");
ensure($identity->db === $name && $identity->role === 'claims_bench' && $identity->vector
    && $identity->isolation === 'read committed' && $identity->migrations === null
    && $identity->cluster === getenv('L05_CLUSTER') && str_starts_with($identity->cluster, 'l05_'), 'Unsafe database');
$timings['bootstrap_ms'] = (hrtime(true) - $clock) / 1e6;
$clock = hrtime(true);
ensure($kernel->call('migrate', ['--force' => true]) === 0, 'Migration failed');
ensure($db->selectOne("SELECT indisvalid AND indisunique AS ok FROM pg_index
    WHERE indexrelid='public.claims_unique_idx'::regclass")->ok, 'Index missing');

(new SocialPlatformSeeder)->run();
$subjects = app(SubjectRegistrationService::class);
$service = app(ClaimRegistrationService::class);
[$unit, $orthogonal, $decoy, $near] = vectors($kind);
$samples = [];
$scenarios = ['new_claim', 'exact', 'semantic', 'new_subject'];
$cases = [];
$total = max($iterations, (int) ceil($warmup / 4));
for ($i = 0; $i < $total; $i++) {
    // Each existing subject starts with one anchor, even after warm-up.
    $round = [];
    foreach ($scenarios as $j => $scenario) {
        $key = sprintf('%02d-%08d', $j, $i);
        $subject = 'L05 '.$key;
        $seed = 'Original '.$key;
        $text = $scenario === 'exact' ? $seed : 'Modified '.$key;
        $post = SocialPostFixture::register((string) (10000000 + 4 * $i + $j), '500001', $text);
        $expected = null;
        if ($scenario !== 'new_subject') {
            $model = $subjects->register($subject);
            $claim = Claim::create(['subject_id' => $model->id, 'normalized_text' => $seed, 'embedding' => $unit]);
            if ($scenario !== 'new_claim') {
                $expected = $claim->id;
            }
        }
        $vector = match ($scenario) {
            'semantic' => $near,
            'exact' => $exact === 'natural' ? $unit : $orthogonal,
            default => $orthogonal,
        };
        if ($i === 0 && $scenario !== 'new_subject') {
            $samples[$scenario] = [$model->id, $vector];
        }
        $round[] = [$scenario, new SocialClaimExtractedData($text, $text, $subject), $post, $vector, $expected];
    }
    for ($j = 0; $j < 4; $j++) {
        $cases[] = $round[($j + $i) % 4];
    }
}
if ($size > 1) {
    $db->insert("INSERT INTO claims(subject_id, normalized_text, embedding, created_at, updated_at)
        SELECT s.id, 'Decoy ' || n, ?::vector, now(), now()
        FROM subjects s CROSS JOIN generate_series(1, ?::int) n ORDER BY s.id,n",
        [json_encode($decoy, JSON_THROW_ON_ERROR), $size - 1]);
}
foreach (['claims', 'subjects', 'social_post_versions', 'claim_occurrences'] as $table) {
    $db->statement("ANALYZE $table");
}
$timings['prepare_ms'] = (hrtime(true) - $clock) / 1e6;
$cosine = checkVectors($samples, $size, $exact, $total);
$plans = explainSearch($samples);
$settings = $db->select("SELECT name, setting, unit FROM pg_settings WHERE name IN
    ('shared_buffers','work_mem','effective_cache_size','fsync','synchronous_commit','full_page_writes',
    'wal_level','wal_compression','max_wal_size','checkpoint_timeout','random_page_cost','jit','autovacuum',
    'block_size','max_connections','track_io_timing','effective_io_concurrency') ORDER BY name");
$profile = $mode === 'profile' ? new Profile : null;
$queries = 0;
if (! $profile) {
    $db->listen(static function () use (&$queries): void {
        $queries++;
    });
}
$manager = Laravel\Ai\Ai::getFacadeRoot();
$history = new ReflectionProperty($manager, 'recordedEmbeddingsGenerations');
$rows = [];
$warmRows = [];
$memory = ['prepared' => memory_get_usage()];
shadowTables(true);
$clock = hrtime(true);
for ($index = -$warmup; $index < 4 * $iterations; $index++) {
    if ($index === 0) {
        $timings['php_warm_ms'] = (hrtime(true) - $clock) / 1e6;
        shadowTables(false);
        $clock = hrtime(true);
        $blocks = warmPostgres();
        $timings['pg_warm_ms'] = (hrtime(true) - $clock) / 1e6;
        $initial = snapshot();
        ensure($initial['claims']['rows'] === 3 * $total * $size && $initial['subjects']['rows'] === 3 * $total
            && $initial['claim_occurrences']['rows'] === 0, 'Warmup changed measured data');
        gc_collect_cycles();
        $memory['start'] = memory_get_usage();
    }
    $warming = $index < 0;
    [$scenario, $dto, $post, $vector, $expected] = $cases[$warming ? $index + $warmup : $index];
    Embeddings::fake([[$vector]])->preventStrayEmbeddings();
    $claim = null;
    $error = null;
    $queries = 0;
    $profile?->start();
    memory_reset_peak_usage();
    $before = memory_get_usage();
    $start = hrtime(true);
    try {
        $claim = $service->register($dto, $post);
    } catch (Throwable $e) {
        $error = $e::class;
    }
    $elapsed = (hrtime(true) - $start) / 1e6;
    $delta = memory_get_usage() - $before;
    $peak = memory_get_peak_usage();
    $metrics = $profile?->finish($start) ?? ['sql_count' => $queries];
    ensure($db->transactionLevel() === 0, 'Leaked transaction');
    if (! $error && ($claim->wasRecentlyCreated !== ($expected === null)
        || ($expected !== null && $claim->id !== $expected)
        || $claim->subjectModel->wasRecentlyCreated !== ($scenario === 'new_subject'))) {
        $error = 'UnexpectedRegistration';
    }
    if (! $error && $profile) {
        $fast = $scenario === 'exact';
        $insert = $expected === null;
        $digest = $scenario === 'semantic' || $fast;
        if ($metrics['insert_queries'] !== (int) $insert || $metrics['digest_queries'] !== (int) $digest
            || $metrics['similarity_queries'] !== (int) (! $fast) || $metrics['occurrence_queries'] !== 2
            || $metrics['version_queries'] !== ($fast ? 1 : 2) || $metrics['subject_queries'] !== ($scenario === 'new_subject' ? 2 : 1)
            || $metrics['other_queries'] || in_array(null, $metrics, true) || min($metrics) < 0
            || $metrics['transaction_ms'] > $elapsed || $metrics['fake_gateway_ms'] > $metrics['embedding_phase_ms']
            || abs($metrics['transaction_ms'] - $metrics['begin_ms'] - $metrics['recheck_phase_ms'] - $metrics['subject_phase_ms']
                - $metrics['similarity_phase_ms'] - $metrics['resolution_phase_ms']
                - $metrics['occurrence_phase_ms'] - $metrics['commit_ms']) > 0.00001) {
            $error = 'UnexpectedProfile';
        }
    }
    // The SDK retains every fake prompt. Keep the provider and reset only test history.
    $metrics['embedding_calls'] = count($history->getValue($manager));
    ensure($metrics['embedding_calls'] === (int) ($scenario !== 'exact'), 'Unexpected SDK prompt count');
    $history->setValue($manager, []);
    if ($error) {
        throw new RuntimeException("Stopped at $index $scenario: $error ".json_encode($metrics));
    }
    if ($warming) {
        $warmRows[] = ['scenario' => $scenario, 'total_ms' => $elapsed];
        continue;
    }
    $rows[] = [
        'ordinal' => $index, 'memory_before_bytes' => $before,
        'mode' => $mode, 'scenario' => $scenario, 'iteration' => intdiv($index, 4),
        'total_ms' => $elapsed, 'memory_delta_bytes' => $delta, 'peak_bytes' => $peak,
        'peak_delta_bytes' => $peak - $before, 'created' => (int) ($claim?->wasRecentlyCreated === true),
        'found' => (int) ($claim?->wasRecentlyCreated === false), 'error' => $error,
    ] + $metrics;
}
$memory['end'] = memory_get_usage();
$memory['history_end'] = count($history->getValue($manager));
$final = snapshot();
$counts = [];
foreach (['claims', 'subjects', 'claim_occurrences'] as $table) {
    $counts[$table] = $db->table($table)->count();
}
echo json_encode([
    'service_sha256' => hash_file('sha256', (new ReflectionClass($service))->getFileName()),
    'data_hash' => $db->selectOne("SELECT md5(string_agg(concat_ws('|', s.normalized_name, c.normalized_text,
        md5(vector_send(c.embedding)), o.social_post_version_id, o.original_text), ',' ORDER BY c.id, o.id)) AS hash
        FROM claims c JOIN subjects s ON s.id=c.subject_id LEFT JOIN claim_occurrences o ON o.claim_id=c.id")->hash,
    'timings' => $timings, 'settings' => $settings, 'plans' => $plans, 'cosine' => $cosine,
    'memory' => $memory, 'php_memory_limit' => ini_get('memory_limit'), 'pg_warm_blocks' => $blocks,
    'initial' => $initial, 'final' => $final, 'warm_rows' => $warmRows,
    'php' => PHP_VERSION, 'laravel' => $app->version(), 'postgres' => $identity->pg,
    'vector' => $identity->vector, 'isolation' => $identity->isolation,
    'final_counts' => $counts, 'rows' => $rows,
], JSON_THROW_ON_ERROR);
