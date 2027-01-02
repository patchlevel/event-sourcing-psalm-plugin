# Getting Started

This guide shows you how to enable the plugin and what each of its checks does.
We use a small `Profile` aggregate as the running example throughout the documentation.

## Installation

Install the plugin as a dev dependency:

```bash
composer require --dev patchlevel/event-sourcing-psalm-plugin
```
## Enable the plugin

Psalm ships a command that adds the plugin to your `psalm.xml`:

```bash
vendor/bin/psalm-plugin enable patchlevel/event-sourcing-psalm-plugin
```
You can also register the plugin class yourself:

```xml
<plugins>
    <pluginClass class="Patchlevel\EventSourcingPsalmPlugin\Plugin"/>
</plugins>
```
:::note
The plugin registers all of its checks at once. They are enabled by default and single rules can be turned off, see [configuration](#configuration).
:::

## The example aggregate

Here is a typical aggregate from the event-sourcing library. Its state lives in typed properties
that are assigned inside apply methods, not in a constructor.

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $name;

    public static function create(Uuid $id, string $name): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, $name));

        return $self;
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name;
    }

    public function name(): string
    {
        return $this->name;
    }
}
```
## Property initialization

Psalm reports typed properties that are never assigned in the constructor. For an aggregate that is a
false positive, because the properties are filled when the events are applied. The plugin knows that
`Profile` is an aggregate root and suppresses `PropertyNotSetInConstructor` for it, so the analysis passes.

## Used apply methods

Your code never calls an apply method itself, the library does that when an event is recorded or the
aggregate is loaded. Psalm cannot see these calls. With unused code detection enabled it would report the
apply methods as unused, and with them every event property that is only read there. The plugin marks all
methods with the `#[Apply]` attribute as used, so only code that is really unused is reported.

The same goes for properties with the `#[Id]` attribute. The library reads them, so they are not reported as
unused when your own code does not.

:::note
Subscribers and their methods are not marked as used yet. If Psalm reports a projector as `UnusedClass`, add `@api` to its docblock.
:::

## Typed messages

A subscriber can ask for the whole `Message` instead of the event, for example to read its headers.
The event inside of the message is then only known as `object`. The plugin reads the `#[Subscribe]`
attribute and tells Psalm which event the message contains:

```php
use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Subscribe;
use Patchlevel\EventSourcing\Message\Message;

#[Projector('profile')]
final class ProfileProjector
{
    #[Subscribe(ProfileCreated::class)]
    public function onProfileCreated(Message $message): void
    {
        $event = $message->event(); // ProfileCreated

        echo $event->name;
    }
}
```
If the method has more than one `#[Subscribe]` attribute, the event is a union of all subscribed events.

## Unused properties

Because aggregate state only changes in apply methods, a property that no apply method writes can
never receive a value. Such a property is dead weight: every read of it will fail at runtime. The
plugin reports it as unused:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $name;
    private string $email; // reported

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name;
    }
}
```
Running Psalm now produces:

```
ERROR: UnusedAggregateProperty - Property "email" of aggregate "Profile" is never written
in an #[Apply] method and is therefore unused.
```
The rule does not try to prove *when* a property becomes initialized. That depends on the lifecycle
of your aggregate, which is domain specific knowledge static analysis cannot have. It only checks
that some apply method can populate the property at all. Properties with a default value and static
properties are skipped, they do not depend on an event to have one.

:::note
The opposite case, a private property that is written but never read, is reported by Psalm itself as `UnusedProperty` when unused code detection is enabled. State that only exists for reading belongs in a projection.
:::

## Recording in apply methods

Apply methods are also called while an aggregate is rebuilt from its stored events. If you record a
new event from inside an apply method, that event is recorded again on every replay. The plugin
flags this:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $name;

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name;
        $this->recordThat(new ProfileCreated($event->id, $event->name)); // reported
    }
}
```
Running Psalm now produces:

```
ERROR: RecordThatInApply - Method Profile::recordThat() records an event and is called
from apply method applyProfileCreated().
```
:::note
The check also follows calls into helper methods, so hiding `recordThat()` behind another method does not bypass the rule.
:::

## Writing state outside apply methods

The state of an aggregate must only change inside apply methods. That is what makes the state
reproducible: every change is the result of an applied event. A property that is written anywhere
else, for example directly in a command method, is not backed by an event, so the change is silently
lost the next time the aggregate is loaded from the store. The plugin flags every such write:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $name;

    public static function create(Uuid $id, string $name): self
    {
        $self = new self();
        $self->recordThat(new ProfileCreated($id, $name));
        $self->name = $name; // reported

        return $self;
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name; // allowed
    }
}
```
Running Psalm now produces:

```
ERROR: StateWriteOutsideApply - Aggregate state property "name" should only be written
in an #[Apply] method, but is written in "Profile::create()".
```
Record an event instead and change the state in an `#[Apply]` method.

The rule covers the different ways a property can be mutated: plain assignments, compound assignments like `.=` and `+=`,
increments and decrements, array writes like `$this->items[] = ...`, list destructuring, `unset()` and static
properties.

:::note
This also applies to helper methods inside the aggregate: a private method that assigns a property is reported at the offending line, no matter where it is called from.
:::

## Invalid apply methods

The library reads the apply methods of an aggregate the first time it is used and throws if it cannot
map every method to an event. One wrong apply method makes the whole aggregate unusable, and you only
notice at runtime. The plugin reports these mistakes:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;
    private string $name;

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
        $this->name = $event->name;
    }

    #[Apply]
    protected function applyNameChanged(NameChanged $event): void
    {
        $this->name = $event->name;
    }

    #[Apply(NameChanged::class)]
    protected function applyNameChangedAgain(NameChanged $event): void // reported
    {
        $this->name = $event->name;
    }
}
```
Running Psalm now produces:

```
ERROR: InvalidApply - Event NameChanged is applied by applyNameChanged() and applyNameChangedAgain(),
only one apply method per event is allowed.
```
The rule reports:

* an event with more than one apply method,
* an apply method without an event class, neither in the attribute nor as the type of the first parameter,
* an event that is not a class, for example an interface or a scalar type,
* more than one `#[Apply]` attribute without an event class on a method,
* `#[Apply]` attributes with and without an event class on the same method,
* a private apply method in a class that extends `BasicAggregateRoot`, because the library calls it from there,
* an apply method of a child aggregate that is not public.

## Missing apply methods

Recording an event also applies it. If the aggregate has no apply method for the event, the library
throws `ApplyMethodNotFound`. The plugin reports the `recordThat()` call:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Id;

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;

    public function changeName(string $name): void
    {
        $this->recordThat(new NameChanged($name)); // reported
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }
}
```
Running Psalm now produces:

```
ERROR: MissingApply - Aggregate Profile records NameChanged, but has no #[Apply] method
for this event.
```
Add an apply method, or list the event in `#[SuppressMissingApply]` if the aggregate does not need it.
Apply methods of child aggregates and of aggregates named in `#[SharedApplyContext]` count as well.

:::note
Apply methods are found by the exact class of the event. The rule therefore only checks calls where this class is certain: a `new` expression or a variable whose class is final.
:::

## Invalid handlers

The command bus and the query bus find their handlers by the `#[Handle]` and `#[Answer]` attributes and read
the command or query from the first parameter. A method they cannot use fails when the bus is built or when
the command is dispatched. The plugin reports these mistakes:

```php
use Patchlevel\EventSourcing\Aggregate\BasicAggregateRoot;
use Patchlevel\EventSourcing\Aggregate\Uuid;
use Patchlevel\EventSourcing\Attribute\Apply;
use Patchlevel\EventSourcing\Attribute\Handle;
use Patchlevel\EventSourcing\Attribute\Id;

final class ChangeName
{
    public function __construct(
        public readonly Uuid $id, // the #[Id] attribute is missing
        public readonly string $name,
    ) {
    }
}

final class Profile extends BasicAggregateRoot
{
    #[Id]
    private Uuid $id;

    #[Handle]
    public function changeName(ChangeName $command): void // reported
    {
        $this->recordThat(new NameChanged($command->name));
    }

    #[Apply]
    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->id = $event->id;
    }
}
```
Running Psalm now produces:

```
ERROR: InvalidHandler - Command ChangeName handled by changeName() needs a property with the #[Id] attribute,
the aggregate is loaded by it.
```
The rule reports for every handler:

* a `#[Handle]` method without a command class, neither in the attribute nor as the type of the first parameter. The type has to be a class, an interface or a union of those, nullable types are not supported,
* an `#[Answer]` method without a query class. Here the type has to be a single class or interface, a union is not supported.

For handlers in aggregates it also reports:

* a command without a property with the `#[Id]` attribute, or with one that cannot be an `AggregateRootId`, if the handler is not static,
* a static handler that does not return the aggregate,
* a further parameter that is neither a class nor has the `#[Inject]` attribute, because it is filled with a service. The `#[Autowire]` attributes of Symfony are accepted too, the bundle supports them.

Handlers in other classes are called directly by the library. For them it reports:

* a method that is not public,
* a required parameter after the command or query.

## Invalid subscribers

The library reads the methods of a subscriber the first time it is used and throws if the attributes do not fit
together. The plugin checks every class with the `#[Subscriber]`, `#[Projector]` or `#[Processor]` attribute:

```php
use Patchlevel\EventSourcing\Attribute\Projector;
use Patchlevel\EventSourcing\Attribute\Subscribe;

#[Projector('profile')]
final class ProfileProjector
{
    #[Subscribe(ProfileCreated::class)]
    public function onProfileCreated(ProfileCreated $event): void
    {
    }

    #[Subscribe(ProfileCreated::class)]
    public function sendWelcomeMail(ProfileCreated $event): void // reported
    {
    }
}
```
Running Psalm now produces:

```
ERROR: InvalidSubscriber - Event ProfileCreated is subscribed by onProfileCreated() and sendWelcomeMail(),
a subscriber can only listen once to an event.
```
The rule reports:

* an event that is subscribed more than once,
* `Subscribe::ALL` next to single events,
* more than one method with `#[Setup]`, `#[Teardown]`, `#[OnFailed]` or `#[Cleanup]`,
* `#[Teardown]` and `#[Cleanup]` in the same subscriber,
* a method with one of these attributes that is not public,
* a parameter of a subscribe method without a type or with a union or intersection type.

:::note
The rule does not check if the library can fill a parameter. That depends on the argument resolvers you have configured.
:::

## Configuration

All features are enabled by default. You can turn off single features in the configuration of the plugin
in your `psalm.xml`:

```xml
<plugins>
    <pluginClass class="Patchlevel\EventSourcingPsalmPlugin\Plugin">
        <propertyInitialization>false</propertyInitialization>
        <applyMethodUsage>false</applyMethodUsage>
        <subscribeMessageType>false</subscribeMessageType>
        <unusedProperty>false</unusedProperty>
        <noRecordThatWhenApplying>false</noRecordThatWhenApplying>
        <noStateWriteWhenNotApplying>false</noStateWriteWhenNotApplying>
        <invalidApply>false</invalidApply>
        <missingApply>false</missingApply>
        <invalidHandler>false</invalidHandler>
        <invalidSubscriber>false</invalidSubscriber>
    </pluginClass>
</plugins>
```
The rules that report issues can also be configured the same way as other Psalm issues:

```xml
<issueHandlers>
    <PluginIssue name="UnusedAggregateProperty" errorLevel="suppress"/>
    <PluginIssue name="RecordThatInApply" errorLevel="suppress"/>
    <PluginIssue name="StateWriteOutsideApply" errorLevel="suppress"/>
    <PluginIssue name="InvalidApply" errorLevel="suppress"/>
    <PluginIssue name="MissingApply" errorLevel="suppress"/>
    <PluginIssue name="InvalidHandler" errorLevel="suppress"/>
    <PluginIssue name="InvalidSubscriber" errorLevel="suppress"/>
</issueHandlers>
```
To ignore a single finding, use `@psalm-suppress` with the same name, for example `@psalm-suppress StateWriteOutsideApply`.

## Result

With the plugin enabled, Psalm understands your aggregates and subscribers: it stops complaining about properties that are
initialized through events, it knows that apply methods are used, and it knows the event inside of a message. It also
reports properties that no apply method ever writes, events that are recorded in an apply method or without one,
apply methods, handlers and subscribers the library cannot use, and aggregate state that is written outside an
apply method.

## Learn more

* [What the plugin offers](introduction.md)
* [How to build aggregates with patchlevel/event-sourcing](https://patchlevel.dev/docs/event-sourcing/latest/aggregate)
* [How to subscribe to events](https://patchlevel.dev/docs/event-sourcing/latest/subscription)
* [How to use the PHPStan extension](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest)
