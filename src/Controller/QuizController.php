<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/**
 * /admin/quiz/{id}: quizzes (title, questions, answers; one question/answer per line) of the quiz game.
 *
 * @phpstan-import-type Bot from Controller
 */
final class QuizController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }
        return $this->render($bot, []);
    }

    /** @param array<string, string> $params */
    public function save(array $params): Response
    {
        $bot = $this->ownBot($params['id'] ?? null);
        if ($bot === null) {
            return Response::redirect('/admin/start');
        }

        $titles = self::postList('quiztitles');
        $questions = self::postList('quizquestions');
        $answers = self::postList('quizanswers');
        $notes = [];
        $newTitles = $newQuestions = $newAnswers = [];
        foreach ($titles as $key => $title) {
            if (trim($title) === '') {
                continue; // an empty title deletes the quiz
            }
            $question = $questions[$key] ?? '';
            $answer = $answers[$key] ?? '';
            if (count(explode('%SEP%', str_replace("\n", '%SEP%', $question))) !== count(explode('%SEP%', str_replace("\n", '%SEP%', $answer)))) {
                $notes[] = ['type' => 'warning', 'text' => 'Die Anzahl von Fragen und Antworten stimmt im Quiz "' . $title . '" nicht überein!'];
                continue;
            }
            $newTitles[] = $title;
            $newQuestions[] = str_replace(["\r\n", "\r", "\n", "\t"], '%SEP%', $question);
            $newAnswers[] = str_replace(["\r\n", "\r", "\n", "\t"], '%SEP%', $answer);
        }

        $this->app->db->run(
            'UPDATE `bots` SET `b_quiztitles` = ?, `b_quizquestions` = ?, `b_quizanswers` = ?, `b_quizshow` = ? WHERE `b_id` = ?',
            [
                trim(html_entity_decode(implode("\n", $newTitles), ENT_QUOTES)),
                trim(html_entity_decode(implode("\n", $newQuestions), ENT_QUOTES)),
                trim(implode("\n", $newAnswers)),
                self::checked('quizshow'),
                $bot['id'],
            ],
        );
        $notes[] = ['type' => 'success', 'text' => 'Die Einstellungen wurden gespeichert!'];
        return $this->render($bot, $notes);
    }

    /**
     * @param Bot $bot
     * @param list<array{type: string, text: string}> $notes
     */
    private function render(array $bot, array $notes): Response
    {
        $row = $this->app->db->fetch('SELECT `b_quiztitles`, `b_quizquestions`, `b_quizanswers`, `b_quizshow`, `b_cmdsign` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
        $quizzes = [];
        if (($row['b_quiztitles'] ?? '') != '') {
            $questions = explode("\n", (string) $row['b_quizquestions']);
            $answers = explode("\n", (string) $row['b_quizanswers']);
            foreach (explode("\n", trim((string) $row['b_quiztitles'])) as $id => $title) {
                $quizzes[] = [
                    'title' => $title,
                    'questions' => str_replace('%SEP%', "\n", $questions[$id] ?? ''),
                    'answers' => str_replace('%SEP%', "\n", $answers[$id] ?? ''),
                ];
            }
        }
        return $this->botPage('bots/quiz.html.twig', $bot, [
            'quizzes' => $quizzes,
            'show' => (int) ($row['b_quizshow'] ?? 0) !== 0,
            'cmdsign' => (string) ($row['b_cmdsign'] ?? ''),
            'notes' => $notes,
        ]);
    }
}
