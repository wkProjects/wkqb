<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;
use Wkqb\Password;
use Wkqb\Session;

/** Login and logout. */
final class AuthController extends Controller
{
    /** Hash of a random password with the parameters of Password::ARGON_PARAMS, checked for unknown nicks. */
    private const DUMMY_PASSWORD_HASH = '$argon2id$v=19$m=16384,t=6,p=4$TzguTUkzaTBaNTg1R25kTg$nmvmVH87ogx6oeyY0pDZ+aQpJlXN8VTsZ4sbt7Dt1Nc';

    /** @param array<string, string> $params */
    public function form(array $params): Response
    {
        return $this->render([]);
    }

    /** @param array<string, string> $params */
    public function login(array $params): Response
    {
        if ($_POST === []) {
            return $this->render([]);
        }
        $username = trim(self::post('username'));
        $password = self::post('password');
        $user = $this->app->db->fetch('SELECT `u_id`, `u_pass`, `u_nick` FROM `users` WHERE `u_nick` = ?', [$username]);
        // the same answer (and about the same time) for unknown users and wrong passwords,
        // so the form doesn't tell which nicks exist
        $valid = password_verify($password, $user['u_pass'] ?? self::DUMMY_PASSWORD_HASH);
        if ($user === null || !$valid) {
            return $this->render([['type' => 'error', 'text' => 'Nickname oder Passwort ist falsch!']]);
        }
        Session::login($this->app->baseUrl, (int) $user['u_id'], (string) $user['u_nick']);
        if (password_needs_rehash((string) $user['u_pass'], PASSWORD_ARGON2ID, Password::ARGON_PARAMS)) {
            $this->app->db->run('UPDATE `users` SET `u_pass` = ? WHERE `u_id` = ?', [Password::hash($password), $user['u_id']]);
        }
        return Response::redirect('/admin/start');
    }

    /** @param array<string, string> $params */
    public function logout(array $params): Response
    {
        Session::logout($this->app->baseUrl);
        return Response::redirect('/start');
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes): Response
    {
        return $this->page('auth/login.html.twig', ['notes' => $notes]);
    }
}
