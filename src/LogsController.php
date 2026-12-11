<?php

declare(strict_types=1);

/** Activity log viewer — Super User scope only. */
final class LogsController
{
    public function index(): void
    {
        if (!Auth::signedIn()) {
            redirect('/login');
        }

        $scope = (string) (Auth::sessionUser()['scope'] ?? '');
        if ($scope !== 'Super User') {
            http_response_code(403);
            echo layout(
                view('error', [
                    'title'   => 'Not available',
                    'message' => 'Activity logs are only available to Super User accounts.',
                ]),
                ['title' => 'Logs'],
            );

            return;
        }

        echo layout(
            view('logs', [
                'entries' => ActivityLog::read(500),
            ]),
            ['title' => 'Logs'],
        );
    }
}
