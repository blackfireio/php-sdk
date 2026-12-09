<?php

/*
 * This file is part of the Blackfire SDK package.
 *
 * (c) Blackfire <support@blackfire.io>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Blackfire;

use Blackfire\Exception\LogicException;
use Blackfire\Exception\RuntimeException;
use Blackfire\Profile\Configuration as ProfileConfiguration;

class LoopClient
{
    private $client;
    private $maxIterations;
    private $currentIteration = 0;
    private $probe;
    private $signal = false;
    private $enabled = true;
    private $running = false;

    /**
     * @param int $maxIterations The number of iterations
     */
    public function __construct(Client $client, $maxIterations)
    {
        $this->client = $client;
        $this->maxIterations = $maxIterations;
    }

    /**
     * @param int $signal A signal that triggers profiling (like SIGUSR1)
     */
    public function setSignal($signal)
    {
        if (!extension_loaded('pcntl')) {
            throw new RuntimeException('pcntl must be available to use signals.');
        }

        $enabled = &$this->enabled;
        pcntl_signal($signal, function ($signo) use (&$enabled) {
            $enabled = true;
        });

        $this->signal = true;
        $this->enabled = false;
    }

    public function startLoop(?ProfileConfiguration $config = null)
    {
        if ($this->signal) {
            pcntl_signal_dispatch();
        }

        if (!$this->enabled) {
            return;
        }

        if ($this->running) {
            throw new LogicException('Unable to start a loop as one is already running.');
        }

        $this->running = true;

        if (self::startsBatch($this->currentIteration)) {
            $this->probe = $this->createProbe($config);
            $this->probe->enable();
        }
    }

    /**
     * @return Profile|null
     */
    public function endLoop()
    {
        if (!$this->enabled) {
            return;
        }

        if (null === $this->probe) {
            return;
        }

        if (!$this->running) {
            throw new LogicException('Unable to stop a loop as none is running.');
        }

        $this->running = false;

        ++$this->currentIteration;
        if (self::endsBatch($this->currentIteration, $this->maxIterations)) {
            return $this->endProbe();
        }
    }

    /**
     * @internal
     *
     * @param int $iteration The number of iterations already completed in the current batch
     *
     * @return bool
     */
    public static function startsBatch($iteration)
    {
        return 0 === $iteration;
    }

    /**
     * @internal
     *
     * @param int $completedIterations The number of iterations completed in the current batch
     * @param int $maxIterations       The number of iterations of a batch
     *
     * @return bool
     */
    public static function endsBatch($completedIterations, $maxIterations)
    {
        return $completedIterations === $maxIterations;
    }

    private function createProbe($config)
    {
        if (null === $config) {
            $config = new ProfileConfiguration();
        } else {
            $config = clone $config;
        }

        return $this->client->createProbe($config, false);
    }

    private function endProbe()
    {
        $this->currentIteration = 0;

        if ($this->signal) {
            $this->enabled = false;
        }

        return $this->client->endProbe($this->probe);
    }
}
