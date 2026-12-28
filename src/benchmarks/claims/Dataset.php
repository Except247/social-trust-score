<?php

declare(strict_types=1);

use App\Models\Claim;
use Illuminate\Support\Facades\DB;

function vectors(string $kind): array
{
    $a = $b = $c = $near = [];
    for ($i = 0; $i < 1536; $i++) {
        // Three orthogonal sign patterns (Hadamard columns) or basis vectors.
        $dense = $kind === 'dense';
        $a[] = $x = $dense ? 1 / sqrt(1536) : (float) ($i === 0);
        $b[] = $y = $dense ? ($i % 2 ? -$x : $x) : (float) ($i === 1);
        $c[] = $dense ? ($i % 4 < 2 ? -$x : $x) : (float) ($i === 2);
        $near[] = 0.98 * $x + sqrt(1 - 0.98 ** 2) * $y;
    }

    return [$a, $b, $c, $near];
}

function snapshot(): array
{
    $result = [];
    foreach (['subjects', 'claims', 'claim_occurrences', 'social_post_versions'] as $table) {
        $result[$table] = (array) DB::selectOne("SELECT count(*) AS rows,
            pg_total_relation_size('$table') AS bytes, pg_indexes_size('$table') AS index_bytes FROM $table");
    }
    $result['database_bytes'] = DB::selectOne('SELECT pg_database_size(current_database()) AS bytes')->bytes;

    return $result;
}

function checkVectors(array $samples, int $size, string $exact, int $iterations): array
{
    $result = [];
    foreach ($samples as $scenario => [$id, $vector]) {
        $row = DB::selectOne(<<<'SQL'
            SELECT count(*) AS candidates, count(*) FILTER (WHERE distance < 0.05) AS hits,
                   max(1-distance) FILTER (WHERE anchor) AS similarity,
                   max(1-distance) FILTER (WHERE NOT anchor) AS max_decoy
            FROM (SELECT embedding <=> ?::vector AS distance, normalized_text LIKE 'Original %' AS anchor
                  FROM claims WHERE subject_id = ?) scores
            SQL, [json_encode($vector, JSON_THROW_ON_ERROR), $id]);
        $target = match ($scenario) {
            'semantic' => 0.98,
            'exact' => $exact === 'natural' ? 1.0 : 0.0,
            default => 0.0,
        };
        ensure($row->candidates === $size && $row->hits === (int) ($target > 0.95)
            && abs($row->similarity - $target) < 0.00001
            && ($size === 1 || abs($row->max_decoy) < 0.00001), "Invalid cosine: $scenario");
        $result[$scenario] = $row;
    }
    // Verify that every subject has the same candidate set as the sampled subjects.
    $groups = DB::selectOne(<<<'SQL'
        SELECT count(*) AS subjects, min(n) AS smallest, max(n) AS largest, min(anchors) AS anchors,
               max(anchors) AS max_anchors, count(DISTINCT signature) AS variants
        FROM (SELECT subject_id, count(*) n,
              count(*) FILTER (WHERE normalized_text LIKE 'Original %') anchors,
              string_agg(md5(vector_send(embedding)), '' ORDER BY normalized_text LIKE 'Original %', id) signature
              FROM claims GROUP BY subject_id) g
        SQL);
    ensure($groups->subjects === 3 * $iterations && $groups->smallest === $size && $groups->largest === $size
        && $groups->anchors === 1 && $groups->max_anchors === 1 && $groups->variants === 1, 'Unequal candidate sets');

    return $result;
}

function explainSearch(array $samples): array
{
    $plans = [];
    foreach ($samples as $scenario => [$id, $vector]) {
        $query = Claim::query()->where('subject_id', $id)->whereVectorSimilarTo('embedding', $vector, 0.95)->limit(1);
        $row = DB::selectOne('EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '.$query->toSql(), $query->getBindings());
        $plans[$scenario] = json_decode($row->{'QUERY PLAN'}, true, 512, JSON_THROW_ON_ERROR)[0];
    }

    return $plans;
}

function shadowTables(bool $create): void
{
    foreach (['subjects', 'claims', 'claim_occurrences'] as $table) {
        if (! $create) {
            DB::statement("DROP TABLE pg_temp.$table");
            continue;
        }
        DB::statement("CREATE TEMP TABLE $table (LIKE public.$table INCLUDING ALL)");
        DB::statement("INSERT INTO pg_temp.$table SELECT * FROM public.$table");
        DB::statement("CREATE TEMP SEQUENCE warm_$table START 1000000000");
        DB::statement("ALTER TABLE pg_temp.$table ALTER COLUMN id SET DEFAULT nextval('pg_temp.warm_$table')");
        DB::statement("ANALYZE pg_temp.$table");
    }
}

function warmPostgres(): int
{
    $row = DB::selectOne(<<<'SQL'
        WITH base AS (
            SELECT oid, reltoastrelid FROM pg_class
            WHERE relnamespace='public'::regnamespace
              AND relname IN ('claims','subjects','claim_occurrences','social_post_versions','social_posts','social_platforms')
        ), tables AS (
            SELECT oid FROM base UNION SELECT reltoastrelid FROM base WHERE reltoastrelid <> 0
        ), objects AS (
            SELECT oid FROM tables UNION SELECT indexrelid FROM pg_index WHERE indrelid IN (SELECT oid FROM tables)
        )
        SELECT sum(pg_prewarm(oid::regclass)) AS blocks FROM objects
        SQL);

    return (int) $row->blocks;
}
