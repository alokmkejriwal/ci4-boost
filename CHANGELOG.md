# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.0] — unreleased

First release considered fit for other people to try. Pre-1.0: the tool set and
config surface may still change.

### Added

- MCP server over stdio (`php spark boost:mcp --no-header`) with 18 tools:
  `application_info`, `database_connections`, `database_schema`,
  `database_query`, `route_list`, `migration_status`, `model_inspector`,
  `filter_list`, `event_list`, `validation_rule_list`, `shield_info`,
  `service_list`, `config_dump`, `read_log_entries`, `last_error`,
  `get_absolute_url`, `search_docs`, `evaluate_code`.
- `search_docs`: local keyword search over a bundled snapshot of the CodeIgniter
  4 user guide's table of contents (136 pages), returning matching pages with a
  summary and a link to the authoritative manual page. The local counterpart to
  Laravel Boost's hosted, embeddings-backed `search-docs` — coarser, but offline
  and dependency-free, in keeping with the rest of the package.
- `php spark boost:install` — detects configured coding agents and wires up the
  MCP server, guideline files and skills for each.
- `php spark boost:update` — refreshes guidelines and skills.
- `php spark boost:doctor` — diagnoses an install: environment, config, tool
  registry, a real `initialize`/`tools/list` handshake, each agent's config
  file, and database connectivity.
- Support for Claude Code, Cursor, Codex CLI, Windsurf, Zed, GitHub Copilot
  (VS Code), and Antigravity (guidelines/skills only).
- Eight bundled AI guideline documents and five on-demand skills covering
  CodeIgniter 4 and MariaDB conventions.
- Project-level extension points: `.ai/guidelines/*.md`, `.ai/skills/*/SKILL.md`,
  `$additionalTools`, and `Boost::registerAgent()`.
- Guideline/skill **overriding**: a project file with the same name as a bundled
  one replaces it at its original position, matching Laravel Boost's behaviour.
- **Third-party package discovery**: other Composer packages can ship
  `resources/boost/guidelines/*.md` and `resources/boost/skills/{name}/SKILL.md`,
  auto-discovered from `vendor/` via Composer's `installed.json` (with a
  directory-scan fallback). Precedence: bundled → vendor → project.
- Test suite runnable under PHPUnit or standalone (`php tests/standalone.php`),
  covering the protocol layer, the SQL guard, secret redaction, the config
  writers and the installers.

### Security

- `database_query` enforces read-only SQL through a leading-keyword allow-list
  plus a mutation-keyword scan, rejecting stacked statements, comment-obscured
  mutations, `CALL`, `INTO OUTFILE`/`DUMPFILE`, and `EXPLAIN ANALYZE <mutation>`.
  `CALL` and the DDL/DML set cannot be re-enabled through configuration.
- `config_dump` and `shield_info` redact any value whose key looks like a
  credential, recursively, and `config_dump` refuses anything that is not a
  `Config\*` class extending `BaseConfig`.
- `evaluate_code` is not registered at all unless explicitly enabled, and
  `boost:doctor` fails the run if it is enabled while `ENVIRONMENT=production`.

### Notes

- Deliberately has no runtime dependencies beyond PHP and CodeIgniter itself.
  An earlier draft used a third-party MCP SDK; that was replaced with a small
  in-package stdio JSON-RPC implementation so the protocol layer is fully
  testable and the package stays installable on constrained hosts.
- `--no-header` is mandatory when launching `boost:mcp`. CodeIgniter prints a
  CLI banner to stdout before commands run, which corrupts the JSON-RPC stream.
  `boost:install` writes the flag for you and `boost:mcp` refuses to start
  without it.
