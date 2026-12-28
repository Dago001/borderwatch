# ADR-0003: MySQL 8.4 LTS and MySQL Spatial (`SRID 4326`) as Central Database

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
The approved technology stack specifies MySQL 8 (preferably MySQL 8.4 LTS) with MySQL Spatial for geographical records and spatial queries, and SQLite for local mobile storage.

## Decision
1. Standardise on **MySQL 8.4 LTS** (`mysql:8.4` in Docker Compose for development/CI and recommended for production).
2. Use `utf8mb4` (`utf8mb4_unicode_ci`) across all tables for full international Unicode support.
3. Store geospatial coordinates and boundaries using MySQL Spatial types (`POINT`, `POLYGON`, `MULTIPOLYGON`) with explicit **`SRID 4326`** (WGS 84) and `SPATIAL INDEX` on non-nullable geometry columns where queried spatially.
4. Store all timestamps in **UTC** (`TIMESTAMP` / `DATETIME(3)` in UTC) and preserve `occurred_at`, `reported_at`, and `received_at` as distinct columns.

## Consequences
- **Positive:** Full compliance with approved stack, long-term support stability, native spatial indexing without adding a separate GIS database, and accurate global coordinate handling.
- **Negative / Mitigation:** MySQL 8 requires `NOT NULL` + fixed `SRID` on spatially indexed columns; optional coordinates will be stored in a dedicated `incident_locations` table so spatial indexes remain valid and fast.
