<?php

use October\Rain\Events\Dispatcher;
use October\Rain\Events\PriorityDispatcher;
use October\Rain\Events\FakeDispatcher;

/**
 * EventDispatcherTest
 */
class EventDispatcherTest extends TestCase
{
    /**
     * testFakerClass
     */
    public function testFakerClass(): void
    {
        $dispatcher = new PriorityDispatcher;

        $dispatcher->setLaravelDispatcher(new Dispatcher);

        Event::swap(new FakeDispatcher($dispatcher));

        Event::fire(EventDispatcherTest::class);

        Event::assertDispatched(EventDispatcherTest::class);
    }

    public function testFireNullPayloadPassesNullArgument(): void
    {
        $dispatcher = new PriorityDispatcher;
        $dispatcher->setLaravelDispatcher(new Dispatcher);

        $received = [];
        $dispatcher->listen('test.null', function ($arg) use (&$received) {
            $received[] = ['default', func_num_args(), $arg];
        });

        // Fast path (no priority listeners)
        $dispatcher->fire('test.null', null);

        // Slow path (with priority listener)
        $dispatcher->listen('test.null', function ($arg) use (&$received) {
            $received[] = ['priority', func_num_args(), $arg];
        }, 10);
        $dispatcher->fire('test.null', null);

        $this->assertSame([
            ['default', 1, null],
            ['priority', 1, null],
            ['default', 1, null],
        ], $received);
    }

    public function testFireObjectEventSupportsDefaultAndPriorityListeners(): void
    {
        $dispatcher = new PriorityDispatcher;
        $dispatcher->setLaravelDispatcher(new Dispatcher);

        $order = [];
        $event = new stdClass;

        $dispatcher->listen(stdClass::class, function ($e) use (&$order) {
            $order[] = ['default', $e];
        });
        $dispatcher->fire($event);

        $dispatcher->listen(stdClass::class, function ($e) use (&$order) {
            $order[] = ['priority', $e];
        }, 10);
        $dispatcher->fire($event);

        $this->assertSame([
            ['default', $event],
            ['priority', $event],
            ['default', $event],
        ], $order);
    }

    public function testListenOnceClearsWhenHalted(): void
    {
        $dispatcher = new PriorityDispatcher;
        $dispatcher->setLaravelDispatcher(new Dispatcher);

        $calls = 0;
        $dispatcher->listenOnce('test.halt', function () use (&$calls) {
            $calls++;
            return 'stopped';
        });

        $this->assertSame('stopped', $dispatcher->fire('test.halt', [], true));
        $this->assertNull($dispatcher->fire('test.halt', [], true));
        $this->assertSame(1, $calls);
    }

    public function testDirectForwardMethodsMatchLaravelDispatcher(): void
    {
        $dispatcher = new PriorityDispatcher;
        $dispatcher->setLaravelDispatcher(new Dispatcher);

        $this->assertFalse($dispatcher->hasListeners('test.forward'));

        $dispatcher->listen('test.forward', function ($value) {
            return $value * 2;
        });

        $this->assertTrue($dispatcher->hasListeners('test.forward'));
        $this->assertSame([6], $dispatcher->dispatch('test.forward', [3]));
        $this->assertSame(8, $dispatcher->until('test.forward', [4]));
    }
}
