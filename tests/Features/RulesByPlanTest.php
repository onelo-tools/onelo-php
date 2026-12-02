<?php

declare(strict_types=1);

namespace Onelo\Tests\Features;

use Onelo\Features\FeaturesException;
use Onelo\Onelo;
use Onelo\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** #1174: $onelo->features->rulesByPlan() — every plan's flag states. */
final class RulesByPlanTest extends TestCase
{
    private const BODY = [
        'environment' => 'live',
        'plans' => [
            ['plan' => 'free', 'label' => 'Free', 'sort_order' => 1,
                'flags' => [['name' => 'export', 'enabled' => false, 'status' => 'hidden']]],
            ['plan' => 'pro', 'label' => 'Pro', 'sort_order' => 2,
                'flags' => [['name' => 'export', 'enabled' => true, 'status' => 'enabled']]],
        ],
    ];

    public function testSendsSecretKeyAndMapsPlans(): void
    {
        $t = FakeTransport::json(200, self::BODY);
        $onelo = new Onelo(secretKey: 'onelo_sk_live_a', apiUrl: 'https://api.test', transport: $t, featureEnvironment: null);
        $plans = $onelo->features->rulesByPlan();
        self::assertSame([
            ['plan' => 'free', 'label' => 'Free', 'sortOrder' => 1,
                'flags' => [['name' => 'export', 'enabled' => false, 'status' => 'hidden']]],
            ['plan' => 'pro', 'label' => 'Pro', 'sortOrder' => 2,
                'flags' => [['name' => 'export', 'enabled' => true, 'status' => 'enabled']]],
        ], $plans);
        self::assertSame(1, $t->calls);
        self::assertSame('https://api.test/api/sdk/features/rules-by-plan', $t->lastUrl);
        self::assertSame('onelo_sk_live_a', $t->lastHeaders['X-Onelo-Secret-Key']);
    }

    public function testForwardsTheFeatureEnvironment(): void
    {
        $t = FakeTransport::json(200, ['environment' => 'test', 'plans' => []]);
        $onelo = new Onelo(secretKey: 'onelo_sk_live_a', apiUrl: 'https://api.test', transport: $t, featureEnvironment: 'test');
        self::assertSame([], $onelo->features->rulesByPlan());
        self::assertSame('https://api.test/api/sdk/features/rules-by-plan?environment=test', $t->lastUrl);
    }

    public function testPublishableKeyIsRefusedBeforeRequest(): void
    {
        $t = FakeTransport::json(200, self::BODY);
        $onelo = new Onelo(publishableKey: 'onelo_pk_live_a', apiUrl: 'https://api.test', transport: $t);
        $this->expectException(\LogicException::class);
        try {
            $onelo->features->rulesByPlan();
        } finally {
            self::assertSame(0, $t->calls);
        }
    }

    /** @return iterable<array{int}> */
    public static function failingStatuses(): iterable
    {
        yield [403];
        yield [500];
    }

    #[DataProvider('failingStatuses')]
    public function testHttpFailureThrowsWithStatus(int $status): void
    {
        $onelo = new Onelo(secretKey: 'onelo_sk_live_a', apiUrl: 'https://api.test', transport: FakeTransport::json($status, ['detail' => 'nope']));
        try {
            $onelo->features->rulesByPlan();
            self::fail('expected FeaturesException');
        } catch (FeaturesException $e) {
            self::assertSame($status, $e->getCode());
        }
    }

    public function testNetworkFailureThrows(): void
    {
        $onelo = new Onelo(secretKey: 'onelo_sk_live_a', apiUrl: 'https://api.test', transport: FakeTransport::throwing());
        try {
            $onelo->features->rulesByPlan();
            self::fail('expected FeaturesException');
        } catch (FeaturesException $e) {
            self::assertSame(0, $e->getCode());
            self::assertStringContainsString('network error', $e->getMessage());
        }
    }
}
