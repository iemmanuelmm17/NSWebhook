<?php

declare(strict_types=1);

/**
 * Read-only event-payload documentation. Content lives in the git-tracked
 * docs/payloads.json file — there is no UI to create, edit or delete it.
 */
final class DocsController
{
    public function index(): void
    {
        if (!$this->authed()) {
            redirect('/login');
        }

        $path = APP_ROOT . '/docs/payloads.json';
        $models = [];
        $updated = null;
        $loadError = null;

        if (!is_file($path)) {
            $loadError = 'The documentation file is missing (docs/payloads.json).';
        } else {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (!is_array($decoded) || !isset($decoded['models']) || !is_array($decoded['models'])) {
                $loadError = 'The documentation file could not be read. Ask an administrator to check docs/payloads.json.';
            } else {
                $models = $decoded['models'];
                $updated = isset($decoded['updated']) && is_string($decoded['updated'])
                    ? $decoded['updated']
                    : null;
            }
        }

        echo layout(
            view('docs', [
                'models'     => $models,
                'updated'    => $updated,
                'loadError'  => $loadError,
            ]),
            ['title' => 'Docs'],
        );
    }

    private function authed(): bool
    {
        return Auth::signedIn();
    }
}
