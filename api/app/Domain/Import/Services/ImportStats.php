<?php

namespace App\Domain\Import\Services;

use App\Domain\Import\Models\ImportRun;
use Illuminate\Support\Facades\DB;

/**
 * Chunk içinde sayaç biriktirir, sonunda import_runs.stats'a atomik ekler
 * (paralel chunk'lar birbirinin sayısını ezmesin).
 */
class ImportStats
{
    /** @var array<string,int> */
    private array $counts = [];

    public function add(string $key, int $by = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }

    public function get(string $key): int
    {
        return $this->counts[$key] ?? 0;
    }

    /** @return array<string,int> */
    public function all(): array
    {
        return $this->counts;
    }

    public function flush(ImportRun $run): void
    {
        if ($this->counts === []) {
            return;
        }

        $expr = 'stats';
        $bindings = [];
        foreach ($this->counts as $key => $n) {
            $expr = "jsonb_set({$expr}, ARRAY[?]::text[], to_jsonb(COALESCE((stats->>?)::bigint, 0) + ?))";
            array_push($bindings, $key, $key, $n);
        }
        $bindings[] = $run->id;

        DB::update("UPDATE import_runs SET stats = {$expr}, updated_at = now() WHERE id = ?", $bindings);
        $this->counts = [];
    }
}
