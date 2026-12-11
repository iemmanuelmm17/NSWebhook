<?php

declare(strict_types=1);

/**
 * Approval workflow — Super User reviews edit/delete requests filed by
 * lower scopes (e.g. Office Manager) and applies them with their own
 * Super User credentials.
 */
final class ApprovalsController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly NsApi $apiClient,
        private readonly Config $config,
    ) {
    }

    public function index(): void
    {
        if (!Auth::signedIn()) {
            redirect('/login');
        }
        if (!$this->requireSuperUser()) {
            return;
        }

        echo layout(
            view('approvals', [
                'requests' => ApprovalStore::all(),
            ]),
            ['title' => 'Approvals'],
        );
    }

    public function approve(string $id): void
    {
        if (!Auth::signedIn()) {
            redirect('/login');
        }
        Session::requireCsrf();
        if (!$this->requireSuperUser()) {
            return;
        }

        $request = ApprovalStore::find($id);
        if ($request === null || (string) ($request['status'] ?? '') !== 'pending') {
            Session::flash('error', 'That approval request was not found or has already been handled.');
            redirect('/approvals');
        }

        $type = (string) ($request['type'] ?? '');
        $subId = (string) ($request['subscription_id'] ?? '');
        $requester = $this->requesterLabel($request);

        try {
            if ($type === 'update') {
                $requested = is_array($request['requested'] ?? null) ? $request['requested'] : [];
                $payload = [
                    'model'                      => (string) ($requested['model'] ?? ''),
                    'post-url'                   => (string) ($requested['post-url'] ?? ''),
                    'subscription-geo-support'   => 'yes',
                ];

                $this->api(function (string $token) use ($subId, $payload): array {
                    return $this->apiClient->updateSubscription($token, $subId, $payload);
                });
            } elseif ($type === 'delete') {
                $this->api(function (string $token) use ($subId): void {
                    $this->apiClient->deleteSubscription($token, $subId);
                });
            } else {
                Session::flash('error', 'This approval request has an unknown type.');
                redirect('/approvals');
            }
        } catch (ApiException $e) {
            ActivityLog::log('error', sprintf(
                'Approving %s of subscription %s failed (HTTP %d): %s',
                $type,
                $subId,
                $e->getStatus(),
                $e->apiDetail(),
            ), [
                'request_id' => (string) ($request['id'] ?? ''),
                'status'     => $e->getStatus(),
                'api_detail' => $e->apiDetail(),
            ]);
            Session::flash('error', $e->getMessage());
            redirect('/approvals');
        } catch (NetworkException $e) {
            ActivityLog::log('error', sprintf(
                'Approving %s of subscription %s failed: %s',
                $type,
                $subId,
                $e->getMessage(),
            ), ['request_id' => (string) ($request['id'] ?? '')]);
            Session::flash('error', $e->getMessage());
            redirect('/approvals');
        }

        $by = $this->currentUsername();
        ApprovalStore::resolve($id, 'approved', $by);

        ActivityLog::log('approve', sprintf(
            'Approved %s of subscription %s (requested by %s)',
            $type === 'update' ? 'edit' : 'deletion',
            $subId,
            $requester,
        ), [
            'request_id' => $id,
            'type'       => $type,
            'requester'  => $requester,
        ], $by);

        Session::flash('success', sprintf(
            'Approved — %s applied to %s (requested by %s).',
            $type === 'update' ? 'edit' : 'deletion',
            $subId,
            $requester,
        ));
        redirect('/approvals');
    }

    public function reject(string $id): void
    {
        if (!Auth::signedIn()) {
            redirect('/login');
        }
        Session::requireCsrf();
        if (!$this->requireSuperUser()) {
            return;
        }

        $request = ApprovalStore::find($id);
        if ($request === null || (string) ($request['status'] ?? '') !== 'pending') {
            Session::flash('error', 'That approval request was not found or has already been handled.');
            redirect('/approvals');
        }

        $type = (string) ($request['type'] ?? '');
        $subId = (string) ($request['subscription_id'] ?? '');
        $requester = $this->requesterLabel($request);
        $by = $this->currentUsername();

        ApprovalStore::resolve($id, 'rejected', $by);

        ActivityLog::log('reject', sprintf(
            'Rejected %s request for subscription %s (requested by %s)',
            $type === 'update' ? 'edit' : 'delete',
            $subId,
            $requester,
        ), [
            'request_id' => $id,
            'type'       => $type,
            'requester'  => $requester,
        ], $by);

        Session::flash('success', sprintf(
            'Request rejected — the %s of %s was not applied (requested by %s).',
            $type === 'update' ? 'edit' : 'deletion',
            $subId,
            $requester,
        ));
        redirect('/approvals');
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    private function requireSuperUser(): bool
    {
        $scope = (string) (Auth::sessionUser()['scope'] ?? '');
        if ($scope === 'Super User') {
            return true;
        }

        http_response_code(403);
        echo layout(
            view('error', [
                'title'   => 'Not available',
                'message' => 'Approval requests are only available to Super User accounts.',
            ]),
            ['title' => 'Approvals'],
        );

        return false;
    }

    /** @param array<string, mixed> $request */
    private function requesterLabel(array $request): string
    {
        $requester = trim((string) ($request['requester'] ?? ''));
        $domain = trim((string) ($request['requester_domain'] ?? ''));

        if ($requester === '') {
            return 'unknown';
        }

        return $domain !== '' ? $requester . ' (' . $domain . ')' : $requester;
    }

    private function currentUsername(): string
    {
        $user = Auth::sessionUser();

        return (string) ($user['username'] ?? $user['login'] ?? '');
    }

    private function api(callable $fn): mixed
    {
        try {
            return $fn($this->auth->accessToken());
        } catch (ApiException $e) {
            if ($e->getStatus() !== 401 || !$this->auth->isLoggedIn()) {
                throw $e;
            }

            $this->auth->refreshNow();

            return $fn($this->auth->accessToken());
        }
    }
}
