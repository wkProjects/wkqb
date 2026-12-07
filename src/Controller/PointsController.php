<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;
use Wkqb\Bot\Points;

/**
 * /admin/points/{id}: the toplist of the bot's games, the points system on or off, editing, deleting and
 * resetting points. The bot changes the same table through /api/points.php while it runs.
 *
 * @phpstan-import-type Bot from Controller
 */
final class PointsController extends Controller
{
    /** The highest total that can be entered here */
    private const MAX_POINTS = 1_000_000_000;

    public function show(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }
        return $this->render($bot, []);
    }

    public function save(string $id): Response
    {
        $bot = $this->ownBot($id);
        if ($bot === null) {
            return $this->redirectToRoute('member_admin_start');
        }

        $points = new Points($this->app->db);
        $points->setActive($bot['id'], $this->checked('active') === 1);
        $notes = [];

        if ($this->checked('reset') === 1) {
            $points->reset($bot['id']);
            $notes[] = ['type' => 'success', 'text' => 'Alle Punkte wurden zurückgesetzt!'];
            return $this->render($bot, $notes);
        }

        // only rows that were changed on the page: the bot may have handed out points meanwhile
        $before = $this->postList('before');
        $after = $this->postList('points');
        $delete = $this->postList('delete');
        foreach ($this->postList('name') as $key => $name) {
            if (!Points::isValidName($name)) {
                continue;
            }
            if (($delete[$key] ?? '') !== '') {
                $points->set($bot['id'], $name, 0);
                continue;
            }
            $value = trim($after[$key] ?? '');
            if ($value === trim($before[$key] ?? '')) {
                continue;
            }
            if (!self::isPoints($value)) {
                $notes[] = ['type' => 'warning', 'text' => "Die Punkte von {$name} sind ungültig und wurden nicht geändert!"];
                continue;
            }
            $points->set($bot['id'], $name, (int) $value);
        }

        $newName = trim($this->post('newname'));
        $newPoints = trim($this->post('newpoints'));
        if ($newName !== '' || $newPoints !== '') {
            if (!Points::isValidName($newName)) {
                $notes[] = ['type' => 'warning', 'text' => 'Der Name ist ungültig: Erlaubt sind nur Buchstaben (a-z), Ziffern, "_" und "-"!'];
            } elseif (!self::isPoints($newPoints) || (int) $newPoints === 0) {
                $notes[] = ['type' => 'warning', 'text' => "Die Punkte für {$newName} sind ungültig!"];
            } else {
                // added to the points the chatter already has
                $points->add($bot['id'], [$newName => (int) $newPoints]);
            }
        }

        $notes[] = ['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!'];
        return $this->render($bot, $notes);
    }

    private static function isPoints(string $value): bool
    {
        return preg_match('/^\d{1,10}$/D', $value) === 1 && (int) $value <= self::MAX_POINTS;
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $points = new Points($this->app->db);
        return $this->botPage('bots/points.html.twig', $bot, [
            'active' => $points->isActive($bot['id']) ?? false,
            'toplist' => $points->toplist($bot['id'], PHP_INT_MAX),
            'notes' => $notes,
        ]);
    }
}
