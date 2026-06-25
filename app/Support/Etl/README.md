# ETL migration harness

The backbone of every data slice. The legacy MariaDB stays authoritative and is
read **read-only** (a `legacy` connection on a `SELECT`-only DB user); the harness
is the only sanctioned path that writes migrated data into the target.

## Commands

```bash
php artisan etl:install-legacy-sample   # build the dev/test legacy fixture (writable legacy_fixture conn → throwaway *_fixture schema; refuses non-*_fixture targets)
php artisan etl:profile                 # data-quality report → storage/app/private/etl/*.{json,md}
php artisan etl:field-map <table>       # scaffold a field-mapping dictionary entry from the live schema
```

## Pipeline (idempotent, re-runnable batches)

```php
$pipeline = new EtlPipeline($extractor, $transformer, $loader);
$summary  = $pipeline->run('students-2024'); // ['read','loaded','quarantined']
```

- `AbstractExtractor` — streams source rows from the legacy connection in chunks.
- `AbstractTransformer` — legacy→target row map; throws `RejectRecord` to
  quarantine (with helpers: varchar→DATE parse, latin1→utf8mb4 repair).
- `AbstractLoader` — idempotent upsert into the target on a declared unique key.
- Rejects land in `etl_quarantine` with a reason code; runs are tracked in `etl_runs`.

## Data-quality profiler (Part C.8)

`DataQualityProfiler` reports: volume, backup/PK-less exclusion list,
latin1/mojibake risk, string-stored-date parse failures, orphans (implicit-FK
misses), and per-year duplicate identities. Driven by `ProfileConfig` (declares
the implicit FKs/year keys the legacy schema lacks).

## Reconciliation (Acceptance gate)

`ReconciliationReporter` compares legacy vs target by **row count**, **domain
total (sum)**, and **column checksum** — feeding "data reconciliation passes" for
each data slice.

## Field-mapping dictionary tooling (F.3)

`MappingScaffolder` introspects a legacy table and emits a fillable
`FieldMapping` (legacy→target columns, types, transforms, status); it also flags
drift (`unknownColumns`/`unmappedColumns`) against the live schema.

**Files:** `AbstractExtractor`, `AbstractTransformer`, `AbstractLoader`,
`EtlPipeline`, `RejectRecord`, `Profiling/*`, `Reconciliation/*`, `Mapping/*`,
`Console/*`, `Models/{EtlRun,QuarantineRecord}`.
