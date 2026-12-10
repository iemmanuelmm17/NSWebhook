<?php

declare(strict_types=1);

/**
 * Tiny application container so views/helpers can reach the config
 * without threading it through every call.
 */
final class App
{
    public static Config $config;
}
