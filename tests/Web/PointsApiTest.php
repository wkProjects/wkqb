<?php

declare(strict_types=1);

namespace Wkqb\Tests\Web;

use Wkqb\Tests\Support\Response;
use Wkqb\Tests\Support\TestDatabase;
use Wkqb\Tests\Support\WebTestCase;

/** /api/points.php, the points the bot hands out; the contract is described at ApiController::points(). */
final class PointsApiTest extends WebTestCase
{
    private const URL = 'api/points.php?b_id=' . TestDatabase::BOT_ID;
    private const OTHER_BOT = 'other00000';

    protected function tearDown(): void
    {
        TestDatabase::run('DELETE FROM `points`');
        TestDatabase::run('UPDATE `bots` SET `b_pointsactive` = 1 WHERE `b_id` = ?', [TestDatabase::BOT_ID]);
        parent::tearDown();
    }

    public function testEmptyToplist(): void
    {
        $response = $this->browser->get(self::URL);

        $this->assertOk($response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        $this->assertSame(['active' => true, 'toplist' => []], $this->json($response));
    }

    public function testAddSeveralNamesAtOnce(): void
    {
        $response = $this->browser->postJson(self::URL, ['add' => ['Anna' => 5, 'Bernd' => 3, 'anna' => 2, 'ANNA' => 1]]);

        $this->assertOk($response);
        $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
        // keys of a JSON object are unique per spelling here, so the variants are separate entries of the request
        $json = $this->json($response);
        $this->assertTrue($json['active']);
        $this->assertSame(['Anna' => 8, 'Bernd' => 3, 'anna' => 8, 'ANNA' => 8], $json['points']);
        $this->assertSame(2, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        // the last spelling wins
        $this->assertSame('ANNA', TestDatabase::value('SELECT `p_name` FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [TestDatabase::BOT_ID, 'anna']));

        $json = $this->json($this->browser->postJson(self::URL, ['add' => ['annA' => 2]]));
        $this->assertSame(['annA' => 10], $json['points']);
        $this->assertSame('annA', TestDatabase::value('SELECT `p_name` FROM `points` WHERE `b_id` = ? AND `p_key` = ?', [TestDatabase::BOT_ID, 'anna']));
    }

    public function testToplistOrderDenseRanksAndLimit(): void
    {
        $this->browser->postJson(self::URL, ['add' => ['Dora' => 1, 'Anna' => 10, 'Cleo' => 5, 'Bernd' => 10, 'Emil' => 5]]);

        $toplist = $this->json($this->browser->get(self::URL))['toplist'];
        $this->assertSame([
            ['rank' => 1, 'name' => 'Anna', 'points' => 10],
            ['rank' => 1, 'name' => 'Bernd', 'points' => 10],
            ['rank' => 2, 'name' => 'Cleo', 'points' => 5],
            ['rank' => 2, 'name' => 'Emil', 'points' => 5],
            ['rank' => 3, 'name' => 'Dora', 'points' => 1],
        ], $toplist);

        $limited = $this->json($this->browser->get(self::URL . '&limit=3'))['toplist'];
        $this->assertSame($toplist[0], $limited[0]);
        $this->assertCount(3, $limited);
        $this->assertCount(5, $this->json($this->browser->get(self::URL . '&limit=100'))['toplist']);
        $this->assertCount(1, $this->json($this->browser->get(self::URL . '&limit=1'))['toplist']);
    }

    public function testToplistIsLimitedToTenByDefault(): void
    {
        $add = [];
        for ($i = 1; $i <= 12; $i++) {
            $add["Chatter{$i}"] = $i;
        }
        $this->browser->postJson(self::URL, ['add' => $add]);

        $toplist = $this->json($this->browser->get(self::URL))['toplist'];
        $this->assertCount(10, $toplist);
        $this->assertSame('Chatter12', $toplist[0]['name']);
    }

    public function testLookupOfOneName(): void
    {
        $this->browser->postJson(self::URL, ['add' => ['Anna' => 10, 'Bernd' => 4, 'Cleo' => 4]]);

        $this->assertSame(
            ['active' => true, 'name' => 'Bernd', 'points' => 4, 'rank' => 2],
            $this->json($this->browser->get(self::URL . '&name=BERND')),
        );
        $this->assertSame(
            ['active' => true, 'name' => 'Anna', 'points' => 10, 'rank' => 1],
            $this->json($this->browser->get(self::URL . '&name=anna')),
        );
        // unknown: the name as asked
        $this->assertSame(
            ['active' => true, 'name' => 'Niemand', 'points' => 0, 'rank' => null],
            $this->json($this->browser->get(self::URL . '&name=Niemand')),
        );
    }

    public function testNegativeAddClampsAtZeroAndRemovesTheRow(): void
    {
        $this->browser->postJson(self::URL, ['add' => ['Anna' => 5]]);

        $this->assertSame(['Anna' => 2], $this->json($this->browser->postJson(self::URL, ['add' => ['Anna' => -3]]))['points']);
        $this->assertSame(['Anna' => 0], $this->json($this->browser->postJson(self::URL, ['add' => ['Anna' => -100]]))['points']);
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
        $this->assertSame([], $this->json($this->browser->get(self::URL))['toplist']);

        // a negative amount for a chatter without points creates nothing
        $this->assertSame(['Neu' => 0], $this->json($this->browser->postJson(self::URL, ['add' => ['Neu' => -5]]))['points']);
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
    }

    public function testNamesAreWebkicksNicks(): void
    {
        // a-z, digits and "_"; "-" for nicks of the Webkicks team
        $response = $this->browser->postJson(self::URL, ['add' => ['user_1' => 3, 'Team-Support' => 5]]);

        $this->assertOk($response);
        $this->assertSame(5, $this->json($this->browser->get(self::URL . '&name=team-support'))['points']);
        foreach (['Jürgen', 'Ärger', 'émile', 'a.b', 'a+b', 'a/b'] as $name) {
            $this->assertSame(400, $this->browser->postJson(self::URL, ['add' => [$name => 1]])->status, $name);
            $this->assertSame(400, $this->browser->get(self::URL . '&name=' . rawurlencode($name))->status, $name);
        }
        $this->assertSame(2, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]));
    }

    public function testDisablingAndEnabling(): void
    {
        $this->browser->postJson(self::URL, ['add' => ['Anna' => 5]]);

        $this->assertSame(['active' => false], $this->json($this->browser->postJson(self::URL, ['active' => false])));

        $response = $this->browser->postJson(self::URL, ['add' => ['Anna' => 5]]);
        $this->assertClean($response);
        $this->assertSame(409, $response->status);
        $this->assertSame(false, $this->json($response)['active']);
        $this->assertSame(5, (int) TestDatabase::value('SELECT `p_points` FROM `points` WHERE `b_id` = ?', [TestDatabase::BOT_ID]), 'nothing added');

        $this->assertFalse($this->json($this->browser->get(self::URL))['active']);
        $config = $this->json($this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID));
        $this->assertSame(['active' => false], $config['points']);

        $this->assertSame(['active' => true], $this->json($this->browser->postJson(self::URL, ['active' => true])));
        $this->assertOk($this->browser->postJson(self::URL, ['add' => ['Anna' => 5]]));
        $this->assertTrue($this->json($this->browser->get(self::URL))['active']);
        $config = $this->json($this->browser->get('api/config.php?b_id=' . TestDatabase::BOT_ID));
        $this->assertSame(['active' => true], $config['points']);
        $this->assertStringContainsString('/api/points.php?b_id=' . TestDatabase::BOT_ID, (string) $config['api']['points']);
    }

    public function testResetOnlyAffectsThisBot(): void
    {
        $this->browser->postJson(self::URL, ['add' => ['Anna' => 5, 'Bernd' => 3]]);
        TestDatabase::run("INSERT INTO `points` (`b_id`, `p_key`, `p_name`, `p_points`) VALUES (?, 'cleo', 'Cleo', 9)", [self::OTHER_BOT]);

        $this->assertSame(['active' => true, 'deleted' => 2], $this->json($this->browser->postJson(self::URL, ['reset' => true])));

        $this->assertSame([], $this->json($this->browser->get(self::URL))['toplist']);
        $this->assertSame(1, (int) TestDatabase::value('SELECT COUNT(*) FROM `points` WHERE `b_id` = ?', [self::OTHER_BOT]));
        $this->assertSame(0, $this->json($this->browser->postJson(self::URL, ['reset' => true]))['deleted']);
    }

    public function testInvalidPostRequests(): void
    {
        $tooMany = [];
        for ($i = 0; $i < 51; $i++) {
            $tooMany["n{$i}"] = 1;
        }
        $bodies = [
            'invalid json' => '{"add": ',
            'empty body' => '',
            'scalar' => '5',
            'two keys' => '{"add": {"Anna": 1}, "reset": true}',
            'empty object' => '{}',
            'empty list' => '[]',
            'empty add' => '{"add": {}}',
            'add is a list' => '{"add": [["Anna", 1]]}',
            'add is a string' => '{"add": "Anna"}',
            'float amount' => '{"add": {"Anna": 1.5}}',
            'float with zero fraction' => '{"add": {"Anna": 1.0}}',
            'string amount' => '{"add": {"Anna": "5"}}',
            'null amount' => '{"add": {"Anna": null}}',
            'too large amount' => '{"add": {"Anna": 1000001}}',
            'too small amount' => '{"add": {"Anna": -1000001}}',
            'name with space' => '{"add": {"Anna Berta": 1}}',
            'name with colon' => '{"add": {"An:na": 1}}',
            'name with control character' => '{"add": {"An\u0007na": 1}}',
            'empty name' => '{"add": {"": 1}}',
            '51 characters' => json_encode(['add' => [str_repeat('x', 51) => 1]], JSON_THROW_ON_ERROR),
            'more than 50 names' => json_encode(['add' => $tooMany], JSON_THROW_ON_ERROR),
            'reset is not true' => '{"reset": false}',
            'reset is a string' => '{"reset": "true"}',
            'active is not a bool' => '{"active": "false"}',
            'active as number' => '{"active": 0}',
            'unknown key' => '{"foo": 1}',
        ];
        foreach ($bodies as $what => $body) {
            $response = $this->browser->postRaw(self::URL, $body);
            $this->assertClean($response, $what);
            $this->assertSame(400, $response->status, $what);
            $this->assertArrayHasKey('error', $this->json($response), $what);
        }
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `points`'));
        $this->assertTrue($this->json($this->browser->get(self::URL))['active']);
    }

    public function testLimitsOfNamesAndAmountsAreAccepted(): void
    {
        $name = str_repeat('x', 50);
        $response = $this->browser->postJson(self::URL, ['add' => [$name => 1_000_000, 'Neg' => -1_000_000]]);

        $this->assertOk($response);
        $this->assertSame([$name => 1_000_000, 'Neg' => 0], $this->json($response)['points']);

        $many = [];
        for ($i = 0; $i < 50; $i++) {
            $many["n{$i}"] = 1;
        }
        $this->assertOk($this->browser->postJson(self::URL, ['add' => $many]));
    }

    public function testInvalidGetRequests(): void
    {
        foreach (['limit=0', 'limit=101', 'limit=abc', 'limit=-1', 'limit=', 'limit=1.5', 'limit[]=1', 'name=a%20b', 'name=a:b', 'name=', 'name=' . str_repeat('x', 51), 'name[]=x'] as $query) {
            $response = $this->browser->get(self::URL . '&' . $query);
            $this->assertClean($response, $query);
            $this->assertSame(400, $response->status, $query);
        }
    }

    public function testInvalidBotId(): void
    {
        foreach (['../etc', 'ABCDEF1234', 'abc', ''] as $id) {
            $this->assertSame(400, $this->browser->get('api/points.php?b_id=' . $id)->status, $id);
            $this->assertSame(400, $this->browser->postJson('api/points.php?b_id=' . $id, ['reset' => true])->status, $id);
        }
        $this->assertSame(400, $this->browser->get('api/points.php')->status);
    }

    public function testUnknownBot(): void
    {
        $response = $this->browser->get('api/points.php?b_id=0000000000');
        $this->assertClean($response);
        $this->assertSame(404, $response->status);

        $response = $this->browser->postJson('api/points.php?b_id=0000000000', ['add' => ['Anna' => 1]]);
        $this->assertClean($response);
        $this->assertSame(404, $response->status);
        $this->assertSame(0, (int) TestDatabase::value('SELECT COUNT(*) FROM `points`'));
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        $json = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        return $json;
    }
}
