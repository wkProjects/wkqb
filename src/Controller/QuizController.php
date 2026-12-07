<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * /admin/quiz/{id}: quizzes (title, questions, answers; one question/answer per line) of the quiz game.
 *
 * @phpstan-import-type Bot from Controller
 */
final class QuizController extends Controller
{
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

        $titles = $this->postList('quiztitles');
        $questions = $this->postList('quizquestions');
        $answers = $this->postList('quizanswers');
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

        $this->app->db->query(
            'UPDATE `bots` SET `b_quiztitles` = ?, `b_quizquestions` = ?, `b_quizanswers` = ?, `b_quizshow` = ? WHERE `b_id` = ?',
            [
                trim(html_entity_decode(implode("\n", $newTitles), ENT_QUOTES)),
                trim(html_entity_decode(implode("\n", $newQuestions), ENT_QUOTES)),
                trim(implode("\n", $newAnswers)),
                $this->checked('quizshow'),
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
        $row = $this->app->db->one('SELECT `b_quiztitles`, `b_quizquestions`, `b_quizanswers`, `b_quizshow`, `b_cmdsign` FROM `bots` WHERE `b_id` = ?', [$bot['id']]) ?? [];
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
