<?php

declare(strict_types=1);

/** Login / logout handling (OAuth password grant against the API). */
final class AuthController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Config $config,
    ) {
    }

    public function showLogin(): void
    {
        if ($this->auth->isLoggedIn()) {
            redirect('/');
        }

        echo layout(
            view('login', [
                'configured' => $this->config->isConfigured(),
                'apiBase'    => $this->config->str('api_base_url'),
            ]),
            ['title' => 'Sign in'],
        );
    }

    public function login(): void
    {
        if ($this->auth->isLoggedIn()) {
            redirect('/');
        }

        Session::requireCsrf();

        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            Session::flash('error', 'Enter both a username and a password.');
            redirect('/login');
        }

        try {
            $this->auth->attempt($username, $password);
        } catch (ApiException $e) {
            ActivityLog::log('login_fail', sprintf(
                'Sign-in failed for %s (HTTP %d): %s',
                $username,
                $e->getStatus(),
                $e->apiDetail(),
            ), ['status' => $e->getStatus(), 'api_detail' => $e->apiDetail()], $username);
            $_SESSION['old_login'] = $username;
            Session::flash('error', $e->getMessage());
            redirect('/login');
        } catch (NetworkException $e) {
            ActivityLog::log('login_fail', 'Sign-in failed for ' . $username . ': ' . $e->getMessage(), [], $username);
            $_SESSION['old_login'] = $username;
            Session::flash('error', $e->getMessage());
            redirect('/login');
        } catch (RuntimeException $e) {
            error_log('[NSWebhook] login failure: ' . $e->getMessage());
            ActivityLog::log('login_fail', 'Sign-in failed for ' . $username . ': unexpected error.', [], $username);
            $_SESSION['old_login'] = $username;
            Session::flash('error', 'Something went wrong while signing in. Please try again.');
            redirect('/login');
        }

        unset($_SESSION['old_login']);

        $user = $this->auth->user();
        $who = ($user['display_name'] ?? '') !== '' ? $user['display_name'] : $username;

        ActivityLog::log('login_ok', 'Signed in successfully as ' . $who, [], $username);

        // Below Super User: show the approval-workflow notice after login
        // (dismissable per day via "Do not remind me today").
        if (trim((string) ($user['scope'] ?? '')) !== 'Super User') {
            $_SESSION['approval_notice'] = true;
        }

        Session::flash('success', 'Welcome back, ' . $who . '.');

        redirect('/');
    }

    public function logout(): void
    {
        Session::requireCsrf();
        $this->auth->logout();

        // Rotate the session id so the old one cannot be reused.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        Session::flash('success', 'You have been signed out.');
        redirect('/login');
    }
}
