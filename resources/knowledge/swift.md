# Swift 6

## Entry cycle

**An application.** A SwiftUI application has one entry point: the type conforming to `App` and marked
`@main` (exactly one in the whole app; the protocol provides the `main()` the system calls). Its `body` is
made of **scenes** — `WindowGroup`, `Settings` (macOS: the app menu's Settings item), and the others — each
holding the root view of a view hierarchy whose life cycle the system manages. Commands reach the menu bar
through `.commands { … }` on a scene: a `CommandMenu` is a top-level menu, a `CommandGroup` adds items to an
existing one.

From there, an event travels:

1. a view's action (a `Button`, a gesture, a keyboard shortcut, a menu command) calls a method of a model
   object;
2. the model changes its state — on the main actor for anything the interface shows — often after an `await`
   on slower work;
3. the views that read that state are re-evaluated: an `ObservableObject` publishes before its `@Published`
   properties change (`objectWillChange`), an `@Observable` class (macOS 14, iOS 17) tracks the properties a
   view reads.

An AppKit view enters SwiftUI through `NSViewRepresentable` (`makeNSView`, `updateNSView`, and a coordinator
for what flows back); UIKit through `UIViewRepresentable`.

**A command-line tool or a library.** A Swift package (`Package.swift`) declares products and targets: an
executable target runs its `main.swift`, or the type marked `@main`; a library target is an API for the
others.

## Extension mechanisms

- **Protocols and extensions** — behaviour added to a type by conforming to a protocol (`View`, `Scene`,
  `Codable`, `Sendable`), often in an `extension`; protocol extensions give default implementations.
- **Property wrappers** — `@State`, `@Binding`, `@Published`, `@StateObject`, `@ObservedObject`,
  `@Environment`: storage and change notification declared on a property.
- **Macros** — `@Observable`, `@Test`, `#expect`, `#Preview`: code generated at compile time, invisible in
  the file.
- **Closures and delegates** — callbacks passed to views and objects (`action:` closures, completion
  handlers); AppKit and UIKit delegates and target-action, bridged by a representable's coordinator.
- **Notifications and Combine** — `NotificationCenter` and Combine publishers carry events between objects
  that do not hold each other.
- **Environment** — values and objects passed down a view hierarchy without arguments (`.environment(…)`,
  `@Environment`).

## Dependency injection and naming conventions

No container: an owning object (the `App`, a root model) creates the services and passes them to its views
and models by initializer, or down the hierarchy through the environment. Concurrency is part of the type
system: a type or a function belongs to an **isolation domain** — non-isolated, an actor, or a global actor such
as `@MainActor` — and `Sendable` marks what may cross between them. A type conforming to `App` inherits
main-actor isolation.

**Package layout.** `Package.swift` starts with `// swift-tools-version:` and declares products and targets;
sources are collected by target name under `Sources/<Target>`, tests under `Tests/<Target>Tests`. An Xcode
project (`.xcodeproj`, `.xcworkspace`) or a build script can assemble an app instead; an app bundle carries an
`Info.plist`.

**Naming** (Swift API Design Guidelines): `UpperCamelCase` for types and protocols, `lowerCamelCase` for
everything else; names read as English phrases at the call site (`remove(at:)`), argument labels are part of
the name; a protocol describing a capability ends in `-able`, `-ible` or `-ing`.

## Entry points by type

### ui
The `@main` `App` and its scenes; each screen is a `View` named in a scene, a `NavigationLink`, a `sheet`, a
`popover` or an `inspector`; each `Window`, `Settings` and `MenuBarExtra` scene is a window of its own. The
interactive elements (buttons, menus, keyboard shortcuts, `.commands`) are the triggers.

### commands
An executable product of a package (`swift run <product>`). With swift-argument-parser, a type conforming to
`ParsableCommand` (or `AsyncParsableCommand`) is marked `@main`, its options are `@Argument`, `@Option` and
`@Flag` properties, its work is `run()`, and its subcommands are listed in its static `configuration`:
`CommandConfiguration(subcommands: [Add.self, Multiply.self], defaultSubcommand: Add.self)`.

### routes
None in the language: a server framework (Vapor, Hummingbird) declares them and has its own sheet.

### async
Tasks (`Task { … }`, `Task.detached`), task groups and actors; a `Task` inherits the isolation of where it is
created, unless given another. Long work leaves the main actor and comes back to update the interface.

### events
Notifications, Combine publishers, the application's life cycle, and AppKit event monitors.

### integrations
A C library imported through a module map or a bridging header — its functions callable from Swift, its
callbacks given as `@convention(c)` functions — system frameworks (AVFoundation, Speech, Core ML), and
network calls (`URLSession`).

### data
Files the app reads and writes (`FileManager`, `Codable` with `JSONEncoder`/`JSONDecoder`), user defaults
(`UserDefaults`, `@AppStorage`), SwiftData or Core Data stores, and the keychain.

## Tests

- **Swift Testing** (`import Testing`): `@Test` marks a test function (it may be `async` and `throws`),
  `#expect` checks a condition and records the values, `#require` stops the test when it fails (and unwraps an
  optional); `@Suite` groups tests; `@Test(arguments:)` runs one test per input; traits such as `.disabled`,
  `.tags` and `.serialized` change how they run.
- **Tests run in parallel by default**: shared mutable state needs `.serialized` or isolation.
- **XCTest** (`XCTestCase`, `XCTAssert…`) runs side by side with Swift Testing in the same target.
- `swift test` runs a package's tests; Xcode runs a project's; an app built by a script needs a runner of
  its own.

## Known traps

- **Swift 6 language mode makes data races compile errors**: touching main-actor state from a background task,
  or sending a non-`Sendable` value across isolation domains, does not compile. `@unchecked Sendable`
  silences the check without making the type safe.
- **An actor is not a transaction**: its state can change at every `await` inside its own methods.
- **Declaring a conformance in an extension changes isolation**: `App` conformed in an extension is not
  main-actor isolated.
- **A representable's `updateNSView` runs each time SwiftUI has new information for the view**: it compares
  before it resets the AppKit view, or the view loses its own state (selection, scroll, first responder).
- **A test target cannot depend on another test target**; code shared by tests lives in a regular target.
- **`.build/` is SwiftPM's build folder** (its products under `.build/debug`, `.build/release`): not source.
- **Apple's frameworks need the SDK of their platform**: a framework of the latest macOS may not exist on the
  CI runner's SDK or the user's system, and its availability is checked with `#available` and
  `@available`.

## Sources

https://developer.apple.com/documentation/swiftui/app
https://developer.apple.com/documentation/swiftui/settings
https://developer.apple.com/documentation/swiftui/scene/commands(content:)
https://developer.apple.com/documentation/swiftui/nsviewrepresentable
https://developer.apple.com/documentation/observation/observable()
https://developer.apple.com/documentation/combine/observableobject
https://www.swift.org/migration/documentation/swift-6-concurrency-migration-guide/dataracesafety
https://docs.swift.org/swiftpm/documentation/packagemanagerdocs/creatingswiftpackage
https://github.com/swiftlang/swift-testing
https://www.swift.org/documentation/api-design-guidelines/
https://github.com/apple/swift-argument-parser
https://github.com/apple/swift-argument-parser/blob/main/Sources/ArgumentParser/Documentation.docc/Articles/CommandsAndSubcommands.md
https://sources.debian.org/src/swiftlang/6.2.3-1/swiftpm/Documentation/Usage.md
