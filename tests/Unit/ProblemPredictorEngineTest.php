<?php

use App\Services\ProblemPredictor\PredictorEngine;
use App\Services\ProblemPredictor\PredictorEvaluator;

function predictorCatalog(): array
{
    $capstan = fn (int $id, int $n) => ['problem_id' => $id, 'name' => "Capstan {$n}", 'category' => 'capstan'];
    $belt = fn (int $id) => ['problem_id' => $id, 'name' => 'Belt Take Up', 'category' => 'belt'];

    return [
        'A' => ['belt take up' => $belt(1), 'capstan 3' => $capstan(2, 3)],
        'B' => ['belt take up' => $belt(3)],
        'GRIP' => ['claw' => ['problem_id' => 4, 'name' => 'Claw', 'category' => 'claw']],
    ];
}

function predictorFindings(): array
{
    return ['belt' => [10 => 'Aus', 11 => 'Retak'], 'capstan' => [20 => 'Bocor', 21 => 'Oblak']];
}

/** @param  list<array{0:string,1:?int}>  $problems */
function predictorPms(string $type, int $count, array $problems, string $date = '2026-10-01', int $firstId = 1): array
{
    $rows = array_map(fn (array $p) => ['key' => $p[0], 'finding_id' => $p[1]], $problems);

    return array_map(fn (int $i) => [
        'pm_id' => $firstId + $i, 'type' => $type, 'date' => $date, 'start' => $date, 'problems' => $rows,
    ], range(0, $count - 1));
}

function predictorEntry(array $entries, string $key): array
{
    return collect($entries)->firstWhere('key', $key);
}

it('shrinks a small type toward the other types that share the problem', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), [
        ...predictorPms('A', 2, [['belt take up', 10]]),
        ...predictorPms('B', 10, [], firstId: 100),
    ]);

    $entry = predictorEntry($engine->forecast('A')['entries'], 'belt take up');

    // (2 + 10 * 0/10) / (2 + 10)
    expect($entry['score'])->toEqualWithDelta(2 / 12, 0.0001)
        ->and($entry['type_hits'])->toBe(2)
        ->and($entry['pool_total'])->toBe(10);
});

it('counts a problem once per PM even with two findings', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), predictorPms('A', 10, [['capstan 3', 20], ['capstan 3', 21]]));

    expect(predictorEntry($engine->forecast('A')['entries'], 'capstan 3')['type_hits'])->toBe(10);
});

it('reports insufficient data instead of a number', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), predictorPms('A', 12, [['belt take up', 10]]));

    expect($engine->forecast('GRIP'))->toBe(['status' => PredictorEngine::INSUFFICIENT, 'entries' => []])
        ->and(new PredictorEngine(predictorCatalog(), predictorFindings(), predictorPms('A', 9, [['belt take up', 10]])))
        ->forecast('A')->toHaveKey('status', PredictorEngine::INSUFFICIENT);
});

it('predicts a type without any PM from the pool, limited to its own catalog', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), predictorPms('A', 10, [['belt take up', 10], ['capstan 3', 20]]));

    $entries = $engine->forecast('B')['entries'];

    expect(array_column($entries, 'key'))->toBe(['belt take up'])
        ->and($entries[0]['type_total'])->toBe(0)
        ->and($entries[0]['score'])->toEqualWithDelta(1.0, 0.0001)
        ->and($entries[0]['problem_id'])->toBe(3);
});

it('attaches the likeliest finding of the problem', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), [
        ...predictorPms('A', 9, [['belt take up', 11]]),
        ...predictorPms('A', 3, [['belt take up', 10]], firstId: 100),
    ]);

    expect(predictorEntry($engine->forecast('A')['entries'], 'belt take up')['finding'])->toBe('Retak');
});

it('moves evidence-backed problems to the front without changing scores', function () {
    $engine = new PredictorEngine(predictorCatalog(), predictorFindings(), [
        ...predictorPms('A', 12, [['belt take up', 10]]),
        ...predictorPms('A', 2, [['capstan 3', 20]], firstId: 100),
    ]);
    $plain = $engine->forecast('A')['entries'];

    $ranked = $engine->withEvidence('A', [['key' => 'capstan 3', 'finding' => 'oblak', 'reason' => 'r']]);

    expect($plain[0]['key'])->toBe('belt take up')
        ->and($ranked[0]['key'])->toBe('capstan 3')
        ->and($ranked[0]['finding'])->toBe('Oblak')
        ->and($ranked[0]['evidence'])->toBe(['r'])
        ->and($ranked[0]['score'])->toBe(predictorEntry($plain, 'capstan 3')['score']);
});

it('maps oil follow-ups to PM catalog problems', function () {
    expect(PredictorEngine::oilFollowUpTargets('Bocor Oli', 'Kapstan 3'))->toBe([['key' => 'capstan 3', 'finding' => 'bocor']])
        ->and(PredictorEngine::oilFollowUpTargets('Bearing Oblak', 'Kapstan 1'))->toBe([['key' => 'capstan 1', 'finding' => 'oblak']])
        ->and(PredictorEngine::oilFollowUpTargets('Baut Kendor', 'Kapstan 1'))->toBe([])
        ->and(array_column(PredictorEngine::oilFollowUpTargets('Bocor Oli', 'Innershaft'), 'key'))->toBe(['innershaft 1', 'innershaft 2'])
        ->and(array_column(PredictorEngine::oilFollowUpTargets('Bearing Oblak', 'Innershaft 2'), 'key'))->toBe(['innershaft 2'])
        ->and(PredictorEngine::oilFollowUpTargets('Level Glass Burem', 'Lainnya'))->toBe([]);
});

it('never trains on the tested PM or on later or same-day PMs', function () {
    $history = [
        ...predictorPms('A', 10, [['belt take up', 10]], '2026-10-01'),
        ...predictorPms('A', 5, [['capstan 3', 20]], '2026-11-01', 100),
    ];

    $report = (new PredictorEvaluator)->backtest(predictorCatalog(), predictorFindings(), $history, []);

    // The first day has nothing earlier; the later PMs only saw belt problems.
    expect($report['skipped'])->toBe(10)
        ->and($report['tested'])->toBe(5)
        ->and($report['all']['engine']['problem_hits'])->toBe(0);
});

it('scores problem hits and stricter problem plus finding hits', function () {
    $result = (new PredictorEvaluator)->score(
        [['key' => 'belt take up', 'finding_id' => 10], ['key' => 'capstan 3', 'finding_id' => 20]],
        [['key' => 'belt take up', 'finding_id' => 10], ['key' => 'capstan 3', 'finding_id' => 21]],
    );

    expect($result['problem_hits'])->toBe(2)->and($result['pair_hits'])->toBe(1);
});
