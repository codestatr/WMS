<?php

declare(strict_types=1);

namespace App\Core;

/**
 * EventDispatcher — lightweight synchronous event bus.
 *
 * Events are plain PHP classes (no interface required).
 * Listeners are callables registered by event class name.
 *
 * Usage:
 *   $dispatcher->listen(PaymentReceived::class, fn($e) => ...);
 *   $dispatcher->dispatch(new PaymentReceived($payment));
 *
 * For IoT integration, core emits domain events that IoT listeners can
 * hook into without touching core code.
 */
class EventDispatcher
{
    /** @var array<string, callable[]> */
    private array $listeners = [];

    /** @var array<string, callable[]> Wildcard listeners (class prefix) */
    private array $wildcards = [];

    // ── Registration ──────────────────────────────────────────────────────────

    /**
     * Register a listener for a specific event class.
     *
     * @param string   $eventClass  FQCN of the event, or '*' for all events
     * @param callable $listener    fn(object $event): void
     */
    public function listen(string $eventClass, callable $listener): void
    {
        if ($eventClass === '*') {
            $this->wildcards[] = $listener;
            return;
        }
        $this->listeners[$eventClass][] = $listener;
    }

    /**
     * Remove all listeners for an event class.
     */
    public function forget(string $eventClass): void
    {
        unset($this->listeners[$eventClass]);
    }

    // ── Dispatch ──────────────────────────────────────────────────────────────

    /**
     * Dispatch an event to all registered listeners.
     * Listeners run synchronously in registration order.
     * Exceptions in listeners are caught and logged; they do not abort
     * subsequent listeners.
     *
     * @param object $event
     * @return object  The (potentially modified) event
     */
    public function dispatch(object $event): object
    {
        $class = get_class($event);

        // Wildcard listeners
        foreach ($this->wildcards as $listener) {
            $this->callListener($listener, $event);
        }

        // Class-specific listeners
        foreach ($this->listeners[$class] ?? [] as $listener) {
            $this->callListener($listener, $event);
        }

        // Parent class / interface listeners (for inheritance)
        foreach (class_parents($event) + class_implements($event) as $parent) {
            foreach ($this->listeners[$parent] ?? [] as $listener) {
                $this->callListener($listener, $event);
            }
        }

        return $event;
    }

    /**
     * Check if any listeners are registered for an event.
     */
    public function hasListeners(string $eventClass): bool
    {
        return !empty($this->listeners[$eventClass]) || !empty($this->wildcards);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function callListener(callable $listener, object $event): void
    {
        try {
            $listener($event);
        } catch (\Throwable $e) {
            // Log but don't let a listener failure cascade
            error_log(sprintf(
                '[EventDispatcher] Listener exception for %s: %s in %s:%d',
                get_class($event),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));
        }
    }
}
