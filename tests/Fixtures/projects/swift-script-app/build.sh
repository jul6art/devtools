#!/bin/sh
# Builds the application without Xcode: swiftc, then the bundle around the binary.
set -eu
mkdir -p build/Notes.app/Contents/MacOS
swiftc -O Sources/*.swift -o build/Notes.app/Contents/MacOS/Notes
cp Info.plist build/Notes.app/Contents/
