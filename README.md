[![Latest Stable Version](https://poser.pugx.org/patchlevel/event-sourcing-psalm-plugin/v)](//packagist.org/packages/patchlevel/event-sourcing-psalm-plugin)
[![License](https://poser.pugx.org/patchlevel/event-sourcing-psalm-plugin/license)](//packagist.org/packages/patchlevel/event-sourcing-psalm-plugin)

# event-sourcing-psalm-plugin

"Psalm that understands your aggregates and catches event sourcing mistakes before runtime."

## Features

* [Property initialization](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#property-initialization) for aggregate roots, so Psalm does not report false uninitialized property errors.
* [Used apply methods](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#used-apply-methods), so Psalm does not report your apply methods and the event properties they read as unused code.
* [Typed messages](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#typed-messages) in subscribers, so Psalm knows which event a message contains.
* [Unused properties](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#unused-properties) are reported when no apply method writes them, because such a property can never receive state from an event.
* [Recording in apply methods](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#recording-in-apply-methods) is reported as an error, because recording events while replaying them leads to duplicated events.
* [Writing state outside apply methods](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#writing-state-outside-apply-methods) is reported as an error, because state that is not derived from an event is lost when the aggregate is reloaded.
* [Invalid apply methods](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#invalid-apply-methods) are reported, because the library refuses to load an aggregate whose apply methods it cannot map to events.
* [Missing apply methods](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#missing-apply-methods) are reported when an aggregate records an event it cannot apply, because the library throws in that case.
* [Invalid handlers](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#invalid-handlers) are reported when the command bus or the query bus cannot call a `#[Handle]` or `#[Answer]` method.
* [Invalid subscribers](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest/getting-started#invalid-subscribers) are reported when the library cannot use the methods of a subscriber, projector or processor.

## Installation

```bash
composer require --dev patchlevel/event-sourcing-psalm-plugin
vendor/bin/psalm-plugin enable patchlevel/event-sourcing-psalm-plugin
```

The plugin requires Psalm 7 and PHP 8.3 or newer.

## Documentation

* Latest [Docs](https://patchlevel.dev/docs/event-sourcing-psalm-plugin/latest)
* Related [Blog](https://patchlevel.dev/blog)

## Integration

* [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing)
* [patchlevel/event-sourcing-phpstan-extension](https://github.com/patchlevel/event-sourcing-phpstan-extension)

## Contributing

We are open to contributions as long as they are in line with
our [BC-Policy](https://patchlevel.dev/our-backward-compatibility-promise).

Also note that the `composer.lock` is always generated with the newest supported PHP version as this is the version our tools run in the CI.
