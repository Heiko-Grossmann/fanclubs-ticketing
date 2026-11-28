<?php

namespace App\Tenancy;

use App\Models\Fanclub;

/**
 * Holds the fanclub (tenant) of the current request or job.
 *
 * Registered as a scoped singleton. Set by the ResolveFanclub middleware
 * for /{fanclub}/... routes; empty for platform routes and console commands.
 */
final class CurrentFanclub
{
    private ?Fanclub $fanclub = null;

    public function set(?Fanclub $fanclub): void
    {
        $this->fanclub = $fanclub;
    }

    public function get(): ?Fanclub
    {
        return $this->fanclub;
    }

    public function id(): ?int
    {
        return $this->fanclub?->getKey();
    }

    public function require(): Fanclub
    {
        return $this->fanclub ?? throw new MissingFanclubContext('No fanclub context is set.');
    }

    /**
     * Run a callback inside the given fanclub context (e.g. platform admin or console).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Fanclub $fanclub, callable $callback): mixed
    {
        $previous = $this->fanclub;
        $this->fanclub = $fanclub;

        try {
            return $callback();
        } finally {
            $this->fanclub = $previous;
        }
    }
}
