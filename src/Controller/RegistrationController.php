<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use WkProjects\WebCore\Database;
use WkProjects\WebCore\DuplicateKeyException;
use WkProjects\WebCore\Mail;
use WkProjects\WebCore\Password;
use WkProjects\WebCore\Users;
use Wkqb\Bot\BotClaim;

/**
 * /register: a new account always comes with a bot (by its id or the credentials of its chat account, see
 * BotClaim), so sign-up bots without a Webkicks account get nowhere. Before anything else the captcha
 * (Captcha) must be solved, and Webkicks is only asked once everything else is fine, so bots can't make
 * us send requests to Webkicks in bulk. Errors show the form again with the entered values (422, passwords are not repeated).
 * Afterwards the new account is logged in and lands on /admin/start.
 */
final class RegistrationController extends Controller
{
    private const NICK_TAKEN = 'Dieser Name ist leider schon vergeben.';
    private const MAIL_TAKEN = 'Diese E-Mail-Adresse wird bereits benutzt.';

    /** The form fields shown again after an error (not the passwords) */
    private const FIELDS = ['username', 'usermail', 'botid', 'chatserver', 'chatname', 'botname', 'tos'];

    public function form(): Response
    {
        return $this->alreadyLoggedIn() ?? $this->registerPage([]);
    }

    /** A new challenge for the captcha widget of the form */
    public function challenge(): Response
    {
        return new Response($this->app->captcha->challenge(), 200, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    public function register(): Response
    {
        if ($response = $this->alreadyLoggedIn()) {
            return $response;
        }
        // First of all, and used up even if the form has errors: one solution, one attempt
        if (!$this->app->captcha->verify($this->post('altcha'))) {
            return $this->registerPage(['Die Prüfung, ob du ein Mensch bist, ist fehlgeschlagen oder abgelaufen. Bitte versuche es noch einmal.'], 422);
        }
        $users = $this->app->users();
        $nick = Users::normalizeNick($this->post('username'));
        $password = $this->post('userpass');
        $mail = trim($this->post('usermail'));
        $bot = [$this->post('botid'), $this->post('chatserver'), $this->post('chatname'), $this->post('botname'), $this->post('passwort')];

        $errors = [];
        $errors[] = match (Users::nickProblem($nick)) {
            'empty' => 'Bitte gib einen Namen ein.',
            'too_long' => 'Der Name darf höchstens ' . Users::MAX_NICK . ' Zeichen lang sein.',
            null => $users->nickExists($nick) ? self::NICK_TAKEN : null,
        };
        $errors[] = Password::problem($password, $this->post('userpass2'));
        $errors[] = Mail::problem($mail);
        if ($users->mailInUse($mail)) {
            $errors[] = self::MAIL_TAKEN;
        }
        if ($this->post('tos') !== '1') {
            $errors[] = 'Das Einverständnis mit unseren Nutzungsbedingungen und den Erläuterungen zum Datenschutz ist erforderlich.';
        }
        if (!BotClaim::attempted($bot[0], $bot[2], $bot[3], $bot[4])) {
            $errors[] = 'Gib bitte die ID deines Bots oder seine Zugangsdaten an.';
        }
        $errors = array_values(array_filter($errors, static fn (?string $e): bool => $e !== null));
        if ($errors !== []) {
            return $this->registerPage($errors, 422);
        }

        // Only now, so invalid forms never reach Webkicks
        $claim = BotClaim::check($this->app, ...$bot);
        if (is_string($claim)) {
            return $this->registerPage([$claim], 422);
        }

        try {
            $userId = $this->app->db->transaction(static function (Database $db) use ($users, $nick, $password, $mail, $claim): int {
                $userId = $users->create($nick, $password, $mail);
                $claim->assign($db, $userId, $nick);
                return $userId;
            });
        } catch (DuplicateKeyException $e) {
            $error = match ($e->key) {
                Users::KEY_NICK => self::NICK_TAKEN,
                Users::KEY_MAIL => self::MAIL_TAKEN,
                default => throw $e,
            };
            return $this->registerPage([$error], 422);
        }
        $this->app->session()->login($userId, 0);
        return $this->redirectToRoute('member_admin_start', status: 303);
    }

    private function alreadyLoggedIn(): ?Response
    {
        return $this->app->user() === null ? null : $this->redirectToRoute('member_admin_start');
    }

    /** @param list<string> $errors */
    private function registerPage(array $errors, int $status = 200): Response
    {
        $form = [];
        foreach (self::FIELDS as $field) {
            $form[$field] = trim($this->post($field));
        }
        return $this->page('auth/register.html.twig', [
            'notes' => array_map(static fn (string $text): array => ['type' => 'error', 'text' => $text], $errors),
            'form' => $form,
            'maxNick' => Users::MAX_NICK,
            'maxMail' => Mail::MAX_LENGTH,
            'minPassword' => Password::MIN_LENGTH,
        ], $status);
    }
}
