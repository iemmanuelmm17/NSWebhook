<?php

declare(strict_types=1);

/** Escape output for HTML contexts. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Send a redirect and stop execution. */
function redirect(string $to): never
{
    header('Location: ' . $to, true, 302);
    exit;
}

/** Render a view file to a string. */
function view(string $name, array $vars = []): string
{
    $file = APP_ROOT . '/views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException("View not found: {$name}");
    }

    extract($vars, EXTR_SKIP);
    ob_start();
    include $file;

    return (string) ob_get_clean();
}

/** Render a view inside the shared layout. */
function layout(string $content, array $vars = []): string
{
    return view('layout', ['content' => $content] + $vars);
}

/** Hidden CSRF input for forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(Session::csrf()) . '">';
}

/** Build a subscription link with a safely encoded id. */
function subscription_url(string $id, string $suffix = ''): string
{
    return '/subscriptions/' . rawurlencode($id) . $suffix;
}
