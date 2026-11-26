<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Auth;
use Wkqb\Http\Response;
use Wkqb\Session;

/** Login and logout. */
final class AuthController extends Controller
{
    public function form(): Response
    {
        return $this->render([]);
    }

    public function login(): Response
    {
        if ($_POST === []) {
            return $this->render([]);
        }
        $error = (new Auth($this->app->db))->attempt(trim(self::post('username')), self::post('password'));
        if ($error !== null) {
            return $this->render([['type' => 'error', 'text' => $error]], 422);
        }
        return Response::redirect('/admin/start');
    }

    public function logout(): Response
    {
        Session::logout();
        return Response::redirect('/start');
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes, int $status = 200): Response
    {
        return $this->page('auth/login.html.twig', ['notes' => $notes], $status);
    }
}
