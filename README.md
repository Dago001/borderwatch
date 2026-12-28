# BORDERWATCH

**Global Border Incident Reporting and Intelligence Support Platform**  
*Connecting Communities. Supporting Safer Borders.*

BORDERWATCH is an independent, international, offline-first platform connecting border communities, authorised field officers, and government agencies through structured incident reporting, traceable digital evidence management, and human-led intelligence support.

> **Status:** Under active staged engineering development. Not certified, compliant, or production-ready.

---

## Repository Structure

```text
borderwatch/
├── backend/     # Laravel modular monolith (PHP 8.3+, REST API /api/v1, queues)
├── web/         # Next.js (App Router, React, TypeScript) officer, admin & community portal
├── mobile/      # Flutter offline-first mobile app (Dart, encrypted SQLite / SQLCipher)
├── analytics/   # Python analytical service (isolated from transactional workflows)
├── infra/       # Docker Compose (MySQL 8.4 LTS, Redis, MinIO), env templates, CI/CD
└── docs/        # Architecture, ADRs, ERD, OpenAPI spec, Threat Model, security & runbooks
```

## Core Architecture Documentation

- [Product Requirements Document](docs/prd.md)
- [System Architecture](docs/architecture.md)
- [Architecture Decision Records](docs/adr/README.md)
- [Tenant Isolation Design](docs/tenant-isolation.md)
- [Threat Model (STRIDE)](docs/threat-model.md)
- [Security Architecture Baseline](docs/security-architecture.md)
- [Database ERD & Schema Architecture](docs/database-erd.md)
- [API Conventions](docs/api-conventions.md) & [OpenAPI 3.1 Specification](docs/api/openapi.yaml)
- [Design Foundations & Multi-Tenant Theming](docs/design-foundations.md)
- [Project Implementation Log](docs/implementation-log.md)

## Quick Start (Infrastructure)

```bash
cp infra/.env.example infra/.env
docker compose -f infra/docker-compose.yml up -d
```

See [docs/implementation-log.md](docs/implementation-log.md) for current stage status and verified capabilities.
