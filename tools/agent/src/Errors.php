<?php

declare(strict_types=1);

namespace WfoAgent;

final class ConfigError extends \RuntimeException
{
}

/** HQ could not be reached, or answered with something the agent cannot use. */
final class HqUnreachable extends \RuntimeException
{
}
