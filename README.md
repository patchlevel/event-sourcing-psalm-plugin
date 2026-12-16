[![Latest Stable Version](https://poser.pugx.org/patchlevel/event-sourcing-psalm-plugin/v)](//packagist.org/packages/patchlevel/event-sourcing-psalm-plugin)
[![License](https://poser.pugx.org/patchlevel/event-sourcing-psalm-plugin/license)](//packagist.org/packages/patchlevel/event-sourcing-psalm-plugin)

# event-sourcing-psalm-plugin

psalm plugin for [event-sourcing](https://github.com/patchlevel/event-sourcing) library.

## installation

```
composer require --dev patchlevel/event-sourcing-psalm-plugin
vendor/bin/psalm-plugin enable Patchlevel\\EventSourcingPsalmPlugin\\Plugin
```

Version 3.3 requires Psalm 7 and PHP 8.3 or newer.

## features

* Properties of aggregate roots are not reported as uninitialized.
* `Message` parameters of `#[Subscribe]` methods know the type of their event.
* `#[Apply]` methods are treated as used, and so are the event properties they read.
* `StateWriteOutsideApply` reports aggregate state which is written outside of an `#[Apply]` method. This state is lost when the aggregate is reloaded.
* `UnusedAggregateProperty` reports aggregate properties which no `#[Apply]` method writes. They can never receive state from an event.
* `RecordThatInApply` reports events which are recorded in an `#[Apply]` method, directly or through other methods of the aggregate. This leads to duplicated events.

Private properties which are written but never read are reported by Psalm itself as `UnusedProperty`.

## configuration

Every rule can be disabled in your `psalm.xml`:

```xml
<issueHandlers>
    <PluginIssue name="StateWriteOutsideApply" errorLevel="suppress" />
    <PluginIssue name="UnusedAggregateProperty" errorLevel="suppress" />
    <PluginIssue name="RecordThatInApply" errorLevel="suppress" />
</issueHandlers>
```

Use `@psalm-suppress` with the same names to ignore a single finding.
