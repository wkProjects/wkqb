<?php

declare(strict_types=1);

namespace Wkqb\Bot;

enum BotPodState
{
    /** Starting or running (also phase "Unknown": the node is unreachable, nothing to decide yet) */
    case Running;
    /** Being deleted; blocks a new start until it's gone */
    case Stopping;
    /** The bot ended with an error (or was killed, e.g. OOMKilled) */
    case Crashed;
    /** The bot ended by itself with exit code 0 */
    case Exited;
    /** The cluster ended the pod (eviction, node shutdown); not the bot's fault */
    case Disrupted;
    /** Didn't start within BotPod::START_TIMEOUT, e.g. the image can't be pulled */
    case Stuck;

    public function isActive(): bool
    {
        return $this === self::Running || $this === self::Stopping;
    }
}
