<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * Registration (disabled on purpose, see register()) and the activation link.
 */
final class RegistrationController extends Controller
{
    /** @param array<string, string> $params */
    public function form(array $params): Response
    {
        return $this->registerPage([]);
    }

    /**
     * Registration is switched off: a valid form ends in the database error message and nothing is stored.
     * (To enable it again: INSERT INTO `users` (`u_nick`, `u_pass`, `u_mail`) VALUES (trim(username), Password::hash(userpass), usermail).)
     *
     * @param array<string, string> $params
     */
    public function register(array $params): Response
    {
        if ($_POST === []) {
            return $this->registerPage([]);
        }
        $username = self::post('username');
        $mail = self::post('usermail');
        $notes = [];
        if (empty($username) || empty(self::post('userpass'))) {
            $notes[] = ['type' => 'error', 'text' => 'Es wurden nicht alle Felder ausgefüllt.'];
        }
        if (self::post('tos') !== '1') {
            $notes[] = ['type' => 'error', 'text' => 'Das Einverständnis mit unseren Nutzungsbedingen und den Erläuterungen zum Datenschutz ist erforderlich.'];
        }
        if (!empty($mail) && filter_var($mail, FILTER_VALIDATE_EMAIL) === false) {
            $notes[] = ['type' => 'error', 'text' => 'Die eMail-Adresse hat kein gültiges Format.'];
        }
        if ($this->app->db->exists('SELECT `u_id` FROM `users` WHERE `u_nick` = ?', [$username])) {
            $notes[] = ['type' => 'error', 'text' => 'Dieser Username ist leider schon vergeben.'];
        }
        if ($this->app->db->exists("SELECT `u_id` FROM `users` WHERE `u_mail` != '' AND `u_mail` = ?", [$mail])) {
            $notes[] = ['type' => 'error', 'text' => 'Diese eMail-Adresse wird bereits benutzt.'];
        }
        if ($notes === []) {
            $notes[] = ['type' => 'error', 'text' => 'Ein Datenbank-Fehler ist aufgetreten, bitte wende dich an den Support!'];
        }
        return $this->registerPage($notes);
    }

    /** @param array<string, string> $params */
    public function activate(array $params): Response
    {
        $code = (string) ($params['code'] ?? '');
        if (!$this->app->db->exists("SELECT `u_id` FROM `users` WHERE MD5(CONCAT_WS('%', `u_nick`, `u_mail`)) = ?", [$code])) {
            $note = ['type' => 'error', 'text' => 'Der Code ist ungültig.'];
        } else {
            $this->app->db->run("UPDATE `users` SET `u_active` = 1 WHERE (MD5(CONCAT_WS('%', `u_nick`, `u_mail`)) = ?)", [$code]);
            $note = ['type' => 'success', 'text' => 'Deine Freischaltung war erfolgreich!'];
        }
        return $this->page('auth/activate.html.twig', ['notes' => [$note]]);
    }

    /** @param list<array{type: string, text: string}> $notes */
    private function registerPage(array $notes): Response
    {
        return $this->page('auth/register.html.twig', ['notes' => $notes]);
    }
}
