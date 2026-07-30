# Contributing

Thanks for considering a contribution.

## Getting set up

```bash
git clone https://github.com/<you>/codeigniter-boost.git
cd codeigniter-boost
composer install
composer check     # style + static analysis + tests
```

If you can't install dev dependencies, the suite also runs with nothing but PHP:

```bash
php tests/standalone.php
```

Both modes run the same test files, so please make sure your change passes both.

## Testing against a real application

The unit suite covers the protocol layer, the SQL guard, redaction and the
installers. It does **not** boot a real CodeIgniter application, so anything
touching framework APIs needs manual verification too:

```bash
# in a real CI4 project, with the package required as a path repository
php spark boost:install --agents=claude_code
php spark boost:doctor --verbose
```

`boost:doctor --verbose` runs every read-only tool once and reports what broke.
Please paste its output in your pull request when you change a tool.

## Adding a tool

1. Add a class in `src/Mcp/Tools/` implementing `ToolInterface` (extend
   `BaseTool` for the common case).
2. Register it in `ToolRegistry::DEFAULT_TOOLS`.
3. Write the description for an *agent*, not a human: say what it returns and
   when to reach for it. This is what determines whether the tool ever gets
   called, and it is the highest-leverage thing in the file.
4. Return structured arrays. Never write to stdout — it belongs to the JSON-RPC
   stream. Never shell out to a `spark` command that uses `CLI::write()`, for
   the same reason (see the comment in `RouteList`).
5. Handle failure by returning `['error' => '...']` rather than throwing, so the
   agent gets a readable message it can act on.
6. Redact anything credential-shaped through `Support\Redactor`.
7. Add coverage. `ToolRegistryTest` enforces metadata rules on every tool
   automatically; add behaviour tests to `ToolBehaviourTest`.

## Adding an editor/agent

Add a class in `src/Install/Agents/` extending `Agent`, register it in
`Agents\Factory::$agents`, and add it to the table in the README. Pick project
markers that are genuinely unique to that editor — sharing a marker with another
agent causes false detection (see the Codex/Antigravity `.agents` case).

## Guidelines and skills

Guideline files live in `resources/guidelines/` and are concatenated in filename
order, so the numeric prefixes matter. Skills live in `resources/skills/<name>/`
and follow the Agent Skills `SKILL.md` format. Keep both concise and actionable;
every token spent here is a token the agent doesn't spend on the user's problem.

## Pull requests

- One logical change per PR.
- Include tests for behaviour changes.
- Update `CHANGELOG.md` under `[Unreleased]`.
- Security-relevant changes (the SQL guard, redaction, `evaluate_code`) will get
  a close read; please explain the threat model you had in mind.

## Reporting security issues

Please don't open a public issue. See [SECURITY.md](SECURITY.md).
