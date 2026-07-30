# Release checklist & readiness assessment

Read this before pushing publicly. It records exactly what is proven, what is
reasoned-but-unproven, and the two things you must do on your own machine.

## Verdict

**Publishable as `v0.2.0` (pre-1.0), after one smoke test on a real project.**
Not yet `v1.0.0` — nothing here has run against a live CodeIgniter application or
a real MariaDB server, because no PHP runtime or Composer access existed in the
environment it was built in.

## What changed from the first draft, and why it matters

The first version had **four defects that would have made it fail immediately for
every user**. All were found by reading CodeIgniter's actual source rather than
trusting assumptions, and all are fixed:

1. **The CLI banner corrupted the protocol.** `Boot::initializeConsole()` writes
   `CodeIgniter vX Command Line Tool — Server Time: …` to stdout before any
   command runs. That text lands in front of the first JSON-RPC message, so every
   editor would report "server disconnected" with no useful explanation.
   *Fix:* `--no-header` is now mandatory — written into MCP configs by
   `boost:install`, enforced by `boost:mcp` (which refuses to start without it and
   explains why), and checked by `boost:doctor`.

2. **`route_list` and `migration_status` were doubly broken.** They called the
   `command()` helper, but `CLI::write()` writes directly to the stdout *stream
   handle*, which bypasses PHP output buffering. So `command()` returned an empty
   string **and** dumped an ASCII table into the JSON-RPC stream, killing the
   session. *Fix:* both tools now read the framework's services
   (`DefinedRouteCollector`, `MigrationRunner`) directly and return structured
   JSON. A `StderrInputOutput` swap also redirects any stray `CLI::write()` from
   app code to stderr as defence in depth.

3. **MCP configs were written to the wrong directory.** `spark` calls
   `chdir(FCPATH)` — i.e. `public/` — before commands run, so relative paths like
   `.mcp.json` resolved to `public/.mcp.json`. *Fix:* `installMcp()` now requires
   an explicit project root. There is a regression test that chdir's into
   `public/` and asserts the file lands in the root.

4. **`event_list` returned garbage.** `Events::$listeners` is
   `[bool $sorted, int[] $priorities, callable[] $callbacks]`, not a list of
   callables; the tool iterated it as though it were the latter. *Fix:* it now
   reads names via reflection and callables via the public `Events::listeners()`.

A further three bugs were found by the test suite once it existed: a crash in
`Server::logError()` when no stream is attached, `SHOW CREATE TABLE` being wrongly
rejected, and — the most serious — **`SMTPPass` not being redacted**, because the
redactor matched `password` but not `pass`. CodeIgniter's own Email config uses
`SMTPPass`, so real SMTP credentials would have been sent to a model provider.

**Architectural change:** the `php-mcp/server` dependency was dropped. Packagist
was unreachable, so its API could only be read from a README and the integration
could never be executed — an unacceptable risk for something billed as production
ready. It was replaced with a ~380-line stdio JSON-RPC server inside the package.
Consequences: zero runtime dependencies, no ReactPHP, installable on shared
hosting, and a protocol layer that is fully testable (and now heavily tested).

## What is actually proven

142 tests, 697 assertions, passing. Every PHP file syntax-checked on PHP 8.5.

| Area | Coverage |
| --- | --- |
| MCP protocol | End-to-end over real stream handles: handshake, version negotiation and fallback, `tools/list`, `tools/call`, argument passing, notifications correctly unanswered, batches, malformed JSON, all four JSON-RPC error codes, and the invariant that stdout carries nothing but one JSON object per line |
| SQL read-only guard | ~35 adversarial cases: plain DML/DDL, stacked statements, comment-obscured mutations, `CALL`, mutating CTEs, `INTO OUTFILE`/`DUMPFILE`, `LOAD_FILE`, plus proof that mutation keywords inside string literals don't cause false rejections and that hard-blocked keywords can't be re-enabled via config |
| Secret redaction | Nested arrays and objects, case-insensitivity, `SMTPPass`, preservation of emptiness, and Shield keys that merely look sensitive |
| Config writers | JSON and TOML: creation, merging, idempotency, preserving other MCP servers and unrelated keys, alternate top-level keys, Windows path escaping, unparseable input |
| Installers | Guideline block replacement, hand-written content preserved, repeated writes are no-ops, user-customized skills never overwritten, project skills override bundled ones, config written to project root not `public/` |
| Tool contracts | Every tool's name/description/schema validated automatically; required fields must exist in `properties`; only `evaluate_code` may be non-read-only |
| Tool behaviour | Against a simulated framework: filtering, truncation, prefix handling, graceful degradation when the DB is unreachable, traversal attempts on `config_dump`, and a check that **no tool leaks a seeded credential through the server** |
| Process level | Server driven through real pipes with a genuine MCP handshake: 7 responses for 7 requests + 1 notification, every line standalone JSON, disabled tools absent from `tools/list`, `DROP TABLE` refused, credential absent from all output, zero noise on stdout |

## What is reasoned but not executed

The framework APIs the tools call were verified by reading CodeIgniter's source
(`listTables`, `getFieldData`, `getIndexData`, `getForeignKeyData`,
`DefinedRouteCollector`, `MigrationRunner::findNamespaceMigrations`/`getHistory`/
`getObjectUid`, `Events::listeners`, `Config\Services`, `Modules` composer
auto-discovery). That method is what caught the four fatal bugs above — but it is
not the same as running the code.

**Specifically unverified:** command auto-discovery through Composer in a real
app; the exact shape of `getFieldData()`/`getIndexData()` output on a live MariaDB
server; `ModelInspector` against real model classes; `ShieldInfo` against a real
Shield install.

## Do these two things before you rely on it

```bash
# 1. In a real CI4 project (path repository, or after tagging)
composer require --dev codeigniter-ps/ci4-boost
php spark boost:install --agents=claude_code
php spark boost:doctor --verbose
```

`boost:doctor --verbose` runs every read-only tool against your real application
and database and reports precisely what breaks. It exists to close this exact gap.
If it is all green, the framework-facing assumptions hold for your setup.

```bash
# 2. Confirm your editor really connects
# Restart the editor, then ask the agent: "call application_info"
```

## Package name (settled)

The package is named **`codeigniter-ps/ci4-boost`**, compliant with Packagist's
submission rules:

- **Why not `codeigniter/…`:** Packagist protects vendor names once any package
  is published under them, and `codeigniter` is held by the CodeIgniter
  Foundation (`codeigniter/framework`). Submission under it is refused without
  their permission ("To be able to publish packages for an already existing
  vendor name you need to be maintainer of at least one package within that
  vendor").
- **`codeigniter-ps` is a distinct vendor**, so it does not collide with the
  Foundation's protected `codeigniter` vendor — Packagist treats vendors as
  exact strings, and you claim `codeigniter-ps` for yourself on first submit.
  It also leaves room for future related packages (e.g.
  `codeigniter-ps/docs-search`). One caution: names implying affiliation with
  an official project can draw a rename request from Packagist maintainers or
  the trademark holder — make the README's unofficial/community status clear
  (it already links to Laravel Boost as inspiration; consider adding "not
  affiliated with the CodeIgniter Foundation" if you want to be safe).
- **The vendor does not need to match your GitHub username.** Vendors are
  claimed at first submission, full stop. So the repo can live at
  `github.com/alokmkejriwal/ci4-boost` (currently wired into `homepage`,
  `support` and the README badge — adjust those three spots if your GitHub
  handle differs) while the package name stays `codeigniter-ps/ci4-boost`.
- Name charset verified against Packagist's rules (lowercase a–z, 0–9, `.`
  `-` `_`, each part starting with a letter/number): passes.
- **No `version` field in composer.json** — deliberately, per the doc, so
  versions come from git tags alone. Don't add one.

## Publishing steps

1. **Check the repo URLs**: `homepage`/`support` in `composer.json` and the
   badge in `README.md` assume `github.com/alokmkejriwal/ci4-boost`. Fix if your
   handle differs. (The package *name* needs no change.)
2. Create the GitHub repository, then:
   `git init && git add . && git commit -m "Initial release" && git push`.
   composer.json is already at the repository root, as Packagist requires.
3. Confirm GitHub Actions goes green (5 jobs: PHPUnit on 8.2–8.4, standalone
   runner, PHPStan, CS, lint). The PHPUnit job runs `composer validate --strict`
   first, which is the same check Packagist applies.

   The first real CI run (never executable in this sandbox) surfaced issues no
   amount of source-reading could have caught:
   - **PHP floor was wrong.** composer.json originally required `php: ^8.1`, but
     `codeigniter4/framework: ^4.4` resolves to the latest matching tag
     (currently 4.7.x), which itself requires PHP ^8.2. CodeIgniter's own
     supported floor has moved to 8.2; the package's floor was bumped to match
     and the CI matrix dropped the 8.1 job accordingly. `php -l` linting still
     runs on 8.1 as a cheap syntax sanity check.
   - **`Config\Modules` not found under the real framework.** CodeIgniter's own
     `BaseConfig::__construct()` unconditionally does `new Modules()`. Every
     real CI4 *application* ships `app/Config/Modules.php`; this package's own
     repo, being a library with no app skeleton, does not — so instantiating
     even our own `Config\Boost` class under the real framework threw. Fixed
     with a `class_alias` stand-in in `tests/bootstrap.php`, scoped to this
     repo's own test suite only.
   - **PHPStan found 23 errors** once run against the real framework's
     actual types. Twelve were `EXIT_SUCCESS`/`EXIT_ERROR` "constant not
     found" (those constants live in `app/Config/Constants.php`, which every
     real CI4 *application* ships but the bare `codeigniter4/framework`
     package does not) — fixed with a PHPStan-only `phpstan-bootstrap.php`
     that defines them, wired in via `bootstrapFiles`. Six were genuine dead
     code once the framework's real types were visible — two dead
     `catch (Throwable)` blocks that can't fire because the class was
     already proven to exist by a prior `class_exists()` check
     (`ModelInspector`, `ServiceList`), a redundant `?? ''`/`?? null`/`?? []`
     on a value PHPStan could prove is never null (`Server::handleToolsCall`,
     `DatabaseQuery::cteNames`, `TomlFileWriter::replaceOrAppendBlock`), and
     a no-op `array_values()` on an array `rsort()` already reindexes
     (`LogFiles`) — all simplified away. The remaining three are
     intentionally defensive checks that are tautological only because of
     *this* CI run's specific dependency versions (a `method_exists()` guard
     for a CLI method added in a newer framework release than our `^4.4`
     floor requires, a `PHP_BINARY !== ''` check for exotic SAPIs PHPStan's
     stubs assume can't happen, and Shield's `class_exists()` detection,
     which is "impossible" only because Shield isn't a dependency of this
     package) — each narrowly ignored in `phpstan.neon.dist`, scoped to the
     exact file and error identifier, with a comment explaining why the
     check stays.
   - **CS-fixer wanted trailing commas** in ~30 files (a rule that wasn't
     active when the code was hand-formatted without the real tool). Applied.
4. Run the real-world smoke test (previous section) on one of your own CI4
   projects and read `boost:doctor --verbose` output.
5. Only after 3 and 4 are green: tag the release. Tags must match Packagist's
   `X.Y.Z` / `vX.Y.Z` format — use:
   `git tag v0.2.0 && git push --tags`
   (Semantic Versioning from here on; suffixes like `v0.3.0-RC1` are also valid.)
6. Submit the repository URL at
   [packagist.org/packages/submit](https://packagist.org/packages/submit).
   New packages are crawled immediately on submission; the search index follows
   within ~5 minutes.
7. **Enable the GitHub hook** (Packagist explicitly asks for this): log in to
   Packagist → your package page → follow the GitHub service-hook instructions.
   Without it, updates are only crawled weekly; with it, every push/tag publishes
   almost instantly.
8. In the GitHub repo settings, enable *Private vulnerability reporting*
   (Security tab) — SECURITY.md points researchers there.

## Known limitations to state up front

- **Pre-1.0**: tool names and config keys may change.
- The SQL guard is defence-in-depth, not a permission system. For a hard
  guarantee, grant the development DB user `SELECT` only.
- Redaction matches key names, so a credential under an innocuous key isn't
  caught.
- Antigravity gets guidelines and skills only; its MCP server must be registered
  manually in the IDE (it has no documented project-level config format — the same
  choice Laravel Boost made).
- `route_list` uses `DefinedRouteCollector` (CI4 4.3+) with a fallback for older
  versions; the fallback loses route names.
- No HTTP transport — stdio only. Fine for local editors, which is the use case.

## Laravel Boost feature parity

Measured against https://laravel.com/docs/13.x/boost:

| Laravel Boost feature | CI4 Boost status |
| --- | --- |
| `boost:install` with agent detection | ✅ `spark boost:install` |
| `boost:update` | ✅ `spark boost:update` (vendor discovery always on, no `--discover` flag needed) |
| MCP server via artisan/spark | ✅ `spark boost:mcp --no-header` |
| Application Info tool | ✅ plus 8 CI4-specific tools Boost doesn't have |
| Database Connections / Query / Schema | ✅ with a stricter read-only guard |
| Last Error / Read Log Entries | ✅ |
| Get Absolute URL | ✅ plus named-route resolution |
| Tinker (code execution) | ✅ `evaluate_code`, opt-in (Boost ships theirs enabled) |
| Browser Logs tool | ❌ needs a JS injector into rendered pages — roadmap |
| Search Docs (hosted 17k-entry semantic API) | ✅ `search_docs` — local keyword index over 136 user guide pages, not semantic search (see roadmap) |
| AI guidelines, composable | ✅ 8 documents |
| Custom guidelines (`.ai/guidelines/`) | ✅ |
| **Overriding** bundled guidelines by matching filename | ✅ |
| Version-aware guidelines (per framework version) | ❌ single set for CI4 4.4+ — roadmap |
| Agent Skills (`SKILL.md`) | ✅ 5 bundled |
| Custom + overriding skills (`.ai/skills/`) | ✅ |
| **Third-party package** guidelines/skills (`resources/boost/…`) | ✅ discovered from vendor/ |
| Extending with custom agents | ✅ `Boost::registerAgent()` |
| `boost:doctor` diagnostics | ✅ (no Laravel equivalent — ours) |

## Suggested roadmap to 1.0

1. `boost:doctor` output from several real projects (different CI4 versions,
   MySQL and MariaDB, Windows and Linux).
2. A CI job that installs a real CodeIgniter app and runs `boost:doctor` against
   a MariaDB service container — this converts the whole "reasoned but not
   executed" section into proven.
3. Upgrade `search_docs` from keyword matching to real semantic search (a local
   SQLite + embeddings index over the userguide) to close the remaining gap
   with Laravel Boost's hosted implementation — current version is a bundled
   136-entry keyword index, not embeddings.
4. Guidelines split by detected CI4 minor version, as Laravel Boost does.
5. Keep `resources/docs-index/index.json` in sync as the CodeIgniter user guide
   changes — it's a manually curated snapshot (v4.7.4, 2026-07-30), not
   auto-generated from the live docs.
