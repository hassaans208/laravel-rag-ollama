<?php

use App\Services\Rag\Rrf;

it('ranks an item highly when it appears near the top of both lists', function () {
    $vectorList = [
        ['id' => 1, 'label' => 'a'],
        ['id' => 2, 'label' => 'b'],
        ['id' => 3, 'label' => 'c'],
    ];

    $textList = [
        ['id' => 1, 'label' => 'a'],
        ['id' => 3, 'label' => 'c'],
        ['id' => 2, 'label' => 'b'],
    ];

    $fused = Rrf::fuse([$vectorList, $textList], k: 60);

    expect($fused[0]['id'])->toBe(1);
});

it('still surfaces an item that only appears in one list', function () {
    $vectorList = [
        ['id' => 1, 'label' => 'a'],
    ];

    $textList = [
        ['id' => 2, 'label' => 'b'],
    ];

    $fused = Rrf::fuse([$vectorList, $textList], k: 60);

    expect($fused)->toHaveCount(2)
        ->and(collect($fused)->pluck('id')->all())->toContain(1, 2);
});

it('respects the limit after merging', function () {
    $vectorList = [
        ['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4],
    ];

    $fused = Rrf::fuse([$vectorList], k: 60, limit: 2);

    expect($fused)->toHaveCount(2);
});

it('gives a higher combined score to an item found by both signals than one found by only one', function () {
    $vectorList = [
        ['id' => 1], ['id' => 2],
    ];

    $textList = [
        ['id' => 1],
    ];

    $fused = Rrf::fuse([$vectorList, $textList], k: 60);
    $byId = collect($fused)->keyBy('id');

    expect($byId[1]['score'])->toBeGreaterThan($byId[2]['score']);
});
