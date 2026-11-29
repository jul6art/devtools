# Python 3

## Entry cycle

**A command.** A Python program starts in its top-level code environment: the module run as a script, with
`python -m package` (which runs the package's `__main__.py`), or through an installed **console script**.
`[project.scripts]` of `pyproject.toml` maps a command name to an object reference, `name = "package.module:
function"`; the installer generates a wrapper that imports the function and calls `sys.exit(function())` — an
integer return is the exit status, `None` is 0. The idiomatic module keeps its `if __name__ == '__main__':`
block to one call of a `main()` function, so that importing the module runs nothing.

A command-line application then:

1. parses the arguments — `argparse` in the standard library, or Typer and Click from the ecosystem;
2. dispatches to the function of the chosen subcommand;
3. that function reads its configuration (a file, often TOML, `os.environ`) and calls the package's modules.

**A service.** A long-running process is a framework's (Django, Flask, FastAPI — each a stack of its own), a
worker consuming a queue (Celery, RQ), or a loop of its own; a scheduled job is a command run by cron or a CI
schedule.

**A notebook or a script.** Analysis code often lives in notebooks or loose scripts run by hand: each is an
entry point only if the project runs it on purpose.

## Extension mechanisms

- **Functions and classes as values** — callables passed and registered: a dispatch `dict` from name to
  function, a strategy object, a callback.
- **Decorators** — `@decorator` wraps or registers a function at import time: `@app.command()` (Typer),
  `@click.command()`, `@pytest.fixture`, `@dataclass`, `@functools.cache`. A registration decorator is an
  entry point declared where the function is defined.
- **Entry-point groups** — `[project.entry-points."group"]` lets installed packages plug into another one
  (plugins), discovered at run time with `importlib.metadata.entry_points()`.
- **Protocols and abstract base classes** — `typing.Protocol` (structural) and `abc.ABC` (nominal) describe
  what a plug-in must provide.
- **Imports are code** — a module runs its top-level statements on first import; registration often happens
  there.

## Dependency injection and naming conventions

No container in the language: objects are built and passed explicitly, configuration is read once (a
`load_config()` returning a `dict` or a dataclass) and handed down; module-level singletons are common. Frameworks
bring their own (FastAPI's `Depends`, pytest's fixtures).

**Project layout.** `pyproject.toml` declares the project (`[project]`: `name`, `requires-python`,
`dependencies`, `optional-dependencies`, scripts and entry points) and the tools' settings (`[tool.<name>]`:
pytest, ruff, mypy). The code is a package — a folder with `__init__.py` — either at the root (flat layout) or
under `src/` (src layout). A lock file pins the environment: `uv.lock` (uv), `poetry.lock`, or requirements
files.

**Naming** (PEP 8): `snake_case` for modules, functions, methods and variables; `CapWords` for classes;
`UPPER_CASE` for module constants; a leading underscore marks a name as internal. A distribution named
`my-tool` is often imported as `my_tool`.

## Entry points by type

### commands
The keys of `[project.scripts]`; the subcommands of the parser behind each:
- **Typer** — `app = typer.Typer()`, one `@app.command()` per function; the command is the function's name
  with underscores turned to dashes (`create_user` → `create-user`), or the name given to the decorator;
- **Click** — `@click.group()` and `@group.command()`;
- **argparse** — `parser.add_subparsers()`, then `add_parser("name")` per subcommand, its function attached
  with `set_defaults(func=…)`.

`python -m package` runs `package/__main__.py`; `<command> --help` lists the subcommands.

### routes
None in the standard library: Django (`urls.py`), Flask (`@app.route`) and FastAPI (`@app.get`) declare them,
each with its own sheet.

### async
`asyncio` tasks (`asyncio.run(main())`, `asyncio.create_task`), threads and processes
(`concurrent.futures`, `multiprocessing`), or a task queue (Celery `@app.task`). The entry point is the
function a worker runs.

### events
Signals and hooks of a framework; `logging` records are logs, not entry points.

### ui
Command-line output, notebooks, or a toolkit (Tkinter, Qt) or web UI framework (Streamlit, Gradio), each a
stack of its own.

### integrations
HTTP clients (`urllib.request`, requests, httpx), cloud SDKs, model hubs and native libraries loaded through
`ctypes` or compiled extensions: each call site is an integration.

### data
Files read and written by the code (CSV, JSON, Parquet, NumPy arrays), databases through `sqlite3` or an ORM
(SQLAlchemy, Django models with their migrations), and machine-learning artefacts (weights, checkpoints)
written to a run folder.

## Tests

- **pytest** collects, from `testpaths` or the current directory, the files named `test_*.py` or
  `*_test.py`, and in them the `test`-prefixed functions and the `test`-prefixed methods of `Test`-prefixed
  classes without `__init__`; `unittest.TestCase` subclasses too.
- Fixtures are functions decorated with `@pytest.fixture`, injected by parameter name; `conftest.py` shares
  them with a folder; `tmp_path` gives each test its own temporary directory; `@pytest.mark.parametrize`
  repeats a test over arguments.
- `uv run pytest`, `python -m pytest` or `pytest` runs them; `-k expression` selects by name, `-x` stops at the
  first failure.
- Usual gates beside the tests: ruff (`ruff check`, `ruff format --check`) and a type checker (mypy, pyright).

## Known traps

- **Test files must have unique basenames** under the default `prepend` import mode, which imports them as
  top-level modules; `--import-mode=importlib` (recommended for new projects) avoids it.
- **A src layout is not importable without installing it** (`pip install -e .`, `uv sync`) or setting
  `pythonpath`; a flat layout is, which can hide a packaging error.
- **Importing runs code**: a module with side effects at its top level (opening files, reading the network,
  registering) runs them in every test and every command that imports it.
- **Mutable default arguments** (`def f(items=[])`) are created once and shared between calls.
- **`sys.exit("message")`** exits with status 1 and prints the message: a `main()` returns an integer or
  `None`.
- **Built and cached folders** — `.venv/`, `__pycache__/`, `.pytest_cache/`, `.mypy_cache/`, `.ruff_cache/` —
  are not source.
- **Floating-point and random results** vary with library versions and seeds: a test that compares them pins
  the seed and compares with a tolerance.

## Sources

https://docs.python.org/3/library/__main__.html
https://docs.python.org/3/library/argparse.html
https://packaging.python.org/en/latest/specifications/entry-points/
https://packaging.python.org/en/latest/specifications/pyproject-toml/
https://docs.pytest.org/en/stable/explanation/goodpractices.html
https://typer.tiangolo.com/tutorial/commands/
https://typer.tiangolo.com/tutorial/commands/name/
https://docs.python.org/3/tutorial/controlflow.html
https://docs.pytest.org/en/stable/how-to/fixtures.html
https://docs.pytest.org/en/stable/how-to/tmp_path.html
https://docs.pytest.org/en/stable/how-to/parametrize.html
https://peps.python.org/pep-0008/
