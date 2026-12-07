<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Auth;

/** Login and logout. */
final class AuthController extends Controller
{
    /** Passwords with umlauts and other non-ASCII characters were once stored in the wrong encoding and no longer match */
    public const NON_ASCII_HINT = 'Dein Passwort enthält Umlaute oder andere Sonderzeichen. Solche Passwörter wurden früher falsch gespeichert. Hast du es seitdem nicht geändert, setze es bitte einmal über „Passwort vergessen“ zurück.';

    public function form(): Response
    {
        return $this->render([]);
    }

    public function login(): Response
    {
        if ($this->request->request->all() === []) {
            return $this->render([]);
        }
        $password = $this->post('password');
        $error = (new Auth($this->app->db))->attempt(trim($this->post('username')), $password, $this->app->session());
        if ($error !== null) {
            $notes = [['type' => 'error', 'text' => $error]];
            // Depends only on what was typed, so it reveals nothing about the account
            if (preg_match('/[^\x00-\x7F]/', $password) === 1) {
                $notes[] = ['type' => 'warning', 'text' => self::NON_ASCII_HINT];
            }
            return $this->render($notes, 422);
        }
        return $this->redirectToRoute('member_admin_start');
    }

    public function logout(): Response
    {
        $this->app->session()->logout();
        return $this->redirectToRoute('start');
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function render(array $notes, int $status = 200): Response
    {
        return $this->page('auth/login.html.twig', ['notes' => $notes], $status);
    }
}
