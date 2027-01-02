# Psalm Plugin for Event Sourcing

A [Psalm](https://psalm.dev/) plugin for the [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing) library.
It teaches Psalm how aggregates and subscribers work so that static analysis stays accurate on event sourced code,
and it catches common mistakes before they ever reach runtime.

## Features

* [Property initialization](getting-started.md#property-initialization) for aggregate roots, so Psalm does not report false uninitialized property errors.
* [Used apply methods](getting-started.md#used-apply-methods), so Psalm does not report your apply methods and the event properties they read as unused code.
* [Typed messages](getting-started.md#typed-messages) in subscribers, so Psalm knows which event a message contains.
* [Unused properties](getting-started.md#unused-properties) are reported when no apply method writes them, because such a property can never receive state from an event.
* [Recording in apply methods](getting-started.md#recording-in-apply-methods) is reported as an error, because recording events while replaying them leads to duplicated events.
* [Writing state outside apply methods](getting-started.md#writing-state-outside-apply-methods) is reported as an error, because state that is not derived from an event is lost when the aggregate is reloaded.
* [Invalid apply methods](getting-started.md#invalid-apply-methods) are reported, because the library refuses to load an aggregate whose apply methods it cannot map to events.
* [Missing apply methods](getting-started.md#missing-apply-methods) are reported when an aggregate records an event it cannot apply, because the library throws in that case.
* [Invalid handlers](getting-started.md#invalid-handlers) are reported when the command bus or the query bus cannot call a `#[Handle]` or `#[Answer]` method.
* [Invalid subscribers](getting-started.md#invalid-subscribers) are reported when the library cannot use the methods of a subscriber, projector or processor.

## Installation

```bash
composer require --dev patchlevel/event-sourcing-psalm-plugin
vendor/bin/psalm-plugin enable patchlevel/event-sourcing-psalm-plugin
```
The plugin requires Psalm 7 and PHP 8.3 or newer. All checks are active as soon as the plugin is enabled,
and single rules can be deactivated in your [Psalm configuration](getting-started.md#configuration).

## Integration

* [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing) is the library this plugin analyses.
* [patchlevel/event-sourcing-phpstan-extension](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest) offers comparable checks for PHPStan.

:::tip
New to the plugin? The [getting started](getting-started.md) guide walks you through enabling it and shows every check in action.
:::
