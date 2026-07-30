# Security Policy

## Reporting a vulnerability

Please report security issues privately via GitHub's
[private vulnerability reporting](https://docs.github.com/en/code-security/security-advisories/guidance-on-reporting-and-writing-information-about-vulnerabilities/privately-reporting-a-security-vulnerability)
on this repository, or by email to alok.kejriwal@hotmail.com. Please don't open a
public issue for anything exploitable.

## What this package exposes, and to whom

Be clear-eyed about what CodeIgniter Boost is: it deliberately gives an AI coding
agent — and therefore the model provider behind it — read access to parts of your
application. That is the point of the tool, but it means the threat model matters.

**Development tool only.** Install it with `--dev` and never run the MCP server
against a production application or a database containing real user data.

### Data that can leave your machine

When an agent calls these tools, the results are sent to whatever model powers
your editor:

| Tool | Exposes |
| --- | --- |
| `database_schema` | Table, column, index and constraint names |
| `database_query` | **Actual row data** from any table the connection can read |
| `config_dump`, `shield_info`, `database_connections` | Configuration values, with credential-shaped keys redacted |
| `read_log_entries`, `last_error` | Log contents, which may include request data |
| `model_inspector`, `route_list`, `filter_list`, `event_list` | Application structure |

`database_query` is the one to think hardest about: pointing it at a database
with production data means an agent can read that data, and it will end up in a
model provider's context. Use a development database with synthetic data.

### Built-in safeguards

- **Read-only SQL.** `database_query` allows only `SELECT`, `SHOW`, `EXPLAIN`,
  `DESCRIBE`/`DESC` and `WITH ... SELECT`, via a leading-keyword allow-list.
  It additionally rejects stacked statements, comment-obscured mutations, `CALL`,
  `INTO OUTFILE`/`INTO DUMPFILE`, `LOAD_FILE`, and mutations reachable through
  `EXPLAIN ANALYZE`. `CALL` and the DDL/DML keywords cannot be re-enabled through
  `$additionalReadOnlyKeywords`.
- **Credential redaction.** `config_dump`, `shield_info` and
  `database_connections` recursively replace values whose key name looks
  sensitive (`pass`, `secret`, `token`, `api_key`, `dsn`, `salt`, `cert`, …).
  Whether a value is *set* is preserved; the value itself is not.
- **Scoped config reads.** `config_dump` accepts a bare class name only, strips
  anything non-alphanumeric, and refuses classes that don't extend
  `CodeIgniter\Config\BaseConfig`.
- **`evaluate_code` is off by default.** It is arbitrary PHP execution in your
  application's context — effectively shell access. It isn't registered unless
  `$enableEvaluateCode = true`, and `boost:doctor` reports a hard failure if it's
  enabled while `ENVIRONMENT=production`.
- **Local transport only.** The server speaks stdio to a process your editor
  launched. It opens no ports and accepts no network connections.

### Reducing exposure

In `app/Config/Boost.php`:

```php
public bool $enableDatabaseQuery = false;  // no row data leaves the machine
public bool $enableEvaluateCode  = false;  // the default
public int  $maxRows             = 20;     // cap how much data any query returns
```

Point Boost at a dedicated development database group, and add generated files
(`.mcp.json`, `CLAUDE.md`, `AGENTS.md`, `.ai/`) to `.gitignore` if they might
otherwise capture environment-specific paths.

### Known limitations

- The SQL guard is a defence-in-depth measure, not a substitute for database
  permissions. For a hard guarantee, grant the connection `SELECT` only.
- Redaction matches on key names. A credential stored under an innocuous key
  (`$magicValue = 'sk-live-…'`) will not be caught.
- Guidelines and skills are plain text loaded into an agent's context. Treat
  files under `.ai/` as code: a malicious guideline can influence agent
  behaviour, so review them like any other dependency.

## Supported versions

Pre-1.0, only the latest minor version receives fixes.
