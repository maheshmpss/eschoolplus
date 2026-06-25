# ADR-007 — The dirty-data fixture lives in a throwaway `*_fixture` schema

**Status:** Accepted · **Slice:** 1 (FU-1) · **Date:** 2026-06-25

## Context

The ETL test fixture installer (`etl:install-legacy-sample`) builds a small,
deliberately *dirty* sample (latin1 columns, plaintext passwords, per-year
duplicates, a dated backup table) so the data-quality profiler has real issues
to detect. It issues `DROP TABLE`. Originally it ran over a connection that could
reach the authoritative 1.27 GB legacy dump — one misconfiguration away from
dropping real tables. (This actually clobbered 6 tables once, since restored.)

## Decision

Route the installer through a dedicated `legacy_fixture` connection pointing at a
**separate throwaway schema whose name must end in `_fixture`**. The command
**hard-stops** if the target schema name does not end in `_fixture`, before any
`DROP`. The app's `legacy` connection stays **read-only** (SELECT-only DB grant +
PDO read-only) and is never written.

## Consequences

- It is structurally impossible for the fixture installer to drop a table in the
  authoritative legacy database — proven by a test asserting the guard refuses
  the real schema.
- Tests and the profiler target `legacy_fixture`; runtime ETL targets `legacy`
  (read-only). Two connections, two schemas, one-way data flow.
- A second line of defence (the name-guard) complements the DB-grant defence, so
  neither a config slip nor a missing grant alone can cause data loss.
