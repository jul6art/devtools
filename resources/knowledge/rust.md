# Rust 2024

## Entry cycle

**A binary.** Execution starts at `fn main()` of a binary crate: `src/main.rs` (the binary named after the
package), each `src/bin/<name>.rs`, or a `[[bin]]` section of `Cargo.toml`. `main` may return
`Result<(), E>`: an `Err` ends the process with a failure status. A command-line application typically:

1. parses the arguments into a type (`Cli::parse()` with clap's derive API);
2. matches the subcommand — one `enum` variant per command — and calls a function of the **library crate**
   of the same package (`src/lib.rs`), which holds the logic so that tests and other binaries reach it;
3. returns, or exits with a code (`std::process::exit`).

**A library.** A library crate has no entry: its public items reachable from `src/lib.rs` (`pub`, re-exported
with `pub use`) are its API. In a workspace, each member crate is a library or a binary; a binary is usually
a thin layer over the libraries beside it.

**A service.** A long-running process loops on its input: a request read from stdin, a socket or an HTTP
framework (Axum, Actix Web — each a stack of its own), dispatched to a handler. A line-oriented protocol
(JSON lines) usually dispatches on a method name in one `match`, each arm an entry point. Work runs on
threads (`std::thread::spawn`) or on an async runtime (`#[tokio::main]`, `tokio::spawn`).

**Called from another language.** A `staticlib` or `cdylib` crate exports functions with the C calling
convention: `#[unsafe(no_mangle)] pub extern "C" fn name(…)`. The host calls them; a C header is often
generated from the Rust declarations (cbindgen).

**Errors.** Recoverable errors travel as `Result<T, E>`, propagated with `?`; a `panic!` is a bug, and unwinds
the thread. Libraries commonly define their error `enum` (often with the `thiserror` crate), applications
commonly wrap them (`anyhow`).

## Extension mechanisms

- **Traits** — behaviour plugged in by implementing a trait (`impl Trait for Type`), used through generics
  (static dispatch) or trait objects (`Box<dyn Trait>`, dynamic dispatch). A seam a test doubles is usually a
  trait.
- **Closures and callbacks** — `Fn`, `FnMut`, `FnOnce` values passed to a function or stored
  (`Box<dyn Fn(Event) + Send>`) and called later: observers, progress reporting.
- **Macros** — `macro_rules!` declarative macros, and procedural macros from a `proc-macro` crate: derives
  (`#[derive(Debug, Clone, Serialize, Deserialize)]`), attributes (`#[tokio::main]`, `#[test]`) and
  function-like macros. A derive generates code the reader never sees in the file.
- **Conditional compilation** — `#[cfg(test)]`, `#[cfg(feature = "name")]`, `#[cfg(target_os = "macos")]`
  include or remove code at compile time. Cargo **features**, declared in `[features]`, are additive and
  unified across the dependency graph.
- **Build scripts** — `build.rs` at the package root is compiled and run before the package: it generates
  code, compiles C or C++ (the `cc` crate), or tells the linker what to link, through `cargo::` lines printed
  on stdout.
- **Modules** — `mod name;` loads `name.rs` or `name/mod.rs`; visibility is private by default, widened with
  `pub`, `pub(crate)`, `pub(super)`.

## Dependency injection and naming conventions

No container: values are constructed explicitly (an associated function `new`, a builder, a configuration
`struct`) and passed down as arguments. Ownership decides who holds what; shared state crosses threads as
`Arc<Mutex<T>>` or `Arc<RwLock<T>>`; configuration comes from arguments, files or `std::env::var`.

**Packages and workspaces.** `Cargo.toml` declares a package (`[package]`) or a workspace (`[workspace]`). A
workspace shares one `Cargo.lock` and one output directory, `target/`, at its root; `members` lists the
crates (often `crates/*`), `[workspace.dependencies]` declares versions once and members inherit them with
`name.workspace = true`, `[workspace.lints]` the lints. A manifest with `[workspace]` and no `[package]` is a
virtual manifest.

**Naming** (the Rust API guidelines): `snake_case` for modules, functions, methods and variables;
`UpperCamelCase` for types, traits and enum variants; `SCREAMING_SNAKE_CASE` for constants and statics.
Getters have no `get_` prefix (`len()`, `first()`); conversions are `as_` (cheap, borrowed), `to_`
(expensive), `into_` (consumes); iterators `iter`, `iter_mut`, `into_iter`. A package named `my-tool` is
the crate `my_tool` in code.

## Entry points by type

### commands
Each binary target is a command: `src/main.rs`, `src/bin/*.rs`, `[[bin]]` (its `name`). With clap's derive
API, the top `struct` carries `#[derive(Parser)]`, the subcommands are the variants of an `enum` with
`#[derive(Subcommand)]` — a variant `RenderAll` is the subcommand `render-all` (kebab-case) — options are
fields with `#[arg(long, short)]`, and doc comments are the help. `cargo run -- --help` lists them.

### routes
None in the standard library. An HTTP framework declares its routes (Axum: `Router::new().route("/path",
get(handler))`; Actix Web: `#[get("/path")]`) and has its own sheet. A JSON-lines or RPC server over stdin or
a socket names its methods in its dispatch `match`.

### async
Threads (`std::thread::spawn`) and channels (`std::sync::mpsc`, crossbeam), a pool (rayon), or async tasks
(`tokio::spawn`) consuming a queue. The entry point is the loop that receives the work.

### events
Callbacks registered on an object, observer traits, channels carrying events; `tracing` events and spans
(`info!`, `#[instrument]`) are logs, not entry points.

### ui
None in the standard library: a GUI toolkit (egui, iced, Tauri) is a stack of its own. A Rust core often has
its interface in another language, through FFI.

### integrations
- **Exported to C**: `extern "C"` functions with `#[unsafe(no_mangle)]`, in a crate whose `crate-type` is
  `staticlib` or `cdylib`.
- **Imported from C**: an `unsafe extern "C" { … }` block, linked with `#[link(name = "…")]` or by a build
  script.
- **Network clients** (reqwest, ureq), message brokers, cloud SDKs: each call site is an integration.

### data
An embedded database opened by path (rusqlite `Connection::open`, migrations often SQL run at open, keyed by a
schema version); sqlx (`sqlx::migrate!()`, a `migrations/` folder) or diesel (`migrations/`) against a
server; documents on disk read and written through serde (`serde_json::from_str`, `to_writer`).

## Tests

- **Unit tests** live in the file they test, in `#[cfg(test)] mod tests { … }`, as `#[test]` functions; they
  reach private items.
- **Integration tests** are the files of `tests/`, each compiled as a separate crate that sees only the public
  API.
- **Doc tests**: the code blocks of a library's `///` comments are compiled and run by `cargo test`.
- `cargo test` builds and runs them all; `cargo test name` runs the tests whose name contains `name` (module
  path included); `#[ignore]` excludes a test until `-- --ignored`; `#[should_panic]` expects a panic; a test
  may return `Result`.
- **Tests run in parallel, on threads**: they must not share files, the current directory or environment
  variables — each takes its own temporary directory, or the suite runs with `-- --test-threads=1`.
- Output is captured for passing tests (`-- --show-output` shows it).
- Benchmarks: `benches/` with an external harness (criterion); `#[bench]` needs nightly.
- Usual gates beside the tests: `cargo fmt --check`, `cargo clippy -- -D warnings`, `cargo deny check`
  (licences, advisories).

## Known traps

- **`target/` is build output**, shared by the whole workspace and often gigabytes: never read it as source.
- **Features are unified**: a feature one dependent enables is on for every user of that crate in the build,
  default features included unless `default-features = false`. Resolver 2 and later keep dev-, build- and
  target-specific dependencies apart; edition 2024 implies resolver 3, which prefers dependency versions
  compatible with `rust-version`. A virtual workspace must set `resolver` itself.
- **A build script reruns whenever any file of its package changes**, unless it prints
  `cargo::rerun-if-changed=…`.
- **A panic must not leave an `extern "C"` function**: unwinding out of it aborts the process. Catch it at the
  boundary (`std::panic::catch_unwind`) and turn it into an error code; `panic = "abort"` aborts regardless.
- **Edition 2024**: `#[unsafe(no_mangle)]`, `#[unsafe(export_name = …)]` and `unsafe extern` blocks are
  required, and an unsafe operation inside an `unsafe fn` needs its own `unsafe { }` block (a warning by
  default).
- **Integer overflow panics in debug builds** and is not checked in release builds unless
  `overflow-checks` is on: a test suite in debug sees panics production does not.
- **`HashMap` and `HashSet` iterate in arbitrary order** (randomly seeded hashing): output that must be stable
  — files, hashes, snapshots — sorts its keys or uses `BTreeMap`.
- **At a workspace root**, `cargo test` without `--workspace` runs the root package (or `default-members`);
  in a virtual workspace it runs every member.

## Sources

https://doc.rust-lang.org/cargo/reference/cargo-targets.html
https://doc.rust-lang.org/cargo/reference/workspaces.html
https://doc.rust-lang.org/cargo/reference/features.html
https://doc.rust-lang.org/cargo/reference/build-scripts.html
https://doc.rust-lang.org/book/ch11-02-running-tests.html
https://doc.rust-lang.org/edition-guide/rust-2024/unsafe-attributes.html
https://doc.rust-lang.org/edition-guide/rust-2024/unsafe-extern.html
https://doc.rust-lang.org/edition-guide/rust-2024/unsafe-op-in-unsafe-fn.html
https://doc.rust-lang.org/edition-guide/rust-2024/cargo-resolver.html
https://doc.rust-lang.org/nomicon/ffi.html
https://doc.rust-lang.org/reference/expressions/operator-expr.html
https://doc.rust-lang.org/std/collections/struct.HashMap.html
https://rust-lang.github.io/api-guidelines/naming.html
https://docs.rs/clap/latest/clap/_derive/index.html
