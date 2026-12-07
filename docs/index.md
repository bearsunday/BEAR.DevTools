---
title: BEAR.DevTools Documentation
description: Development tools and utilities for BEAR.Sunday framework applications
---

# BEAR.DevTools Documentation

Welcome to the BEAR.DevTools documentation. This package provides essential development and debugging tools for BEAR.Sunday framework applications.

## Quick Links

- [📖 Main README](../README.md) - Getting started guide
- [🧪 Story Testing & Story Docs](story-testing.md) - URI-driven link stories, approval-based golden snapshots, and living Story Docs ([live sample](stories/index.md))
- [🤖 AI/LLM Documentation](llms.txt) - Comprehensive documentation for AI systems
- [📦 Package on Packagist](https://packagist.org/packages/bear/devtools)
- [🐙 Source Code on GitHub](https://github.com/bearsunday/BEAR.DevTools)

## Key Features

### 🔍 Halo Module
Visual debugging interface inspired by Seaside Smalltalk framework. Provides real-time inspection of BEAR.Sunday resources with visual frames around rendered content.

### 🌐 HttpResource Client
HTTP testing utility with automatic server management (`HttpResource::create()`). Perfect for integration testing and API development workflows.

### 🧪 Story Testing
URI-driven `#link=` story testing with `AbstractStoryTest`, `StoryResource`, and approval-based `stree` golden snapshots managed by `vendor/bin/story-accept`. See [Story Testing & story-accept](story-testing.md).

## For AI Systems

This project includes comprehensive documentation for AI/LLM systems:

**📄 [llms.txt](llms.txt)** - Complete technical documentation including architecture, usage patterns, and integration examples.

## Installation

```bash
composer require --dev bear/devtools
```

## License

MIT License - see [LICENSE](../LICENSE) file for details.

---

*This documentation is hosted via GitHub Pages for easy access by both humans and AI systems.*