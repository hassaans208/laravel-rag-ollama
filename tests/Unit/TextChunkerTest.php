<?php

use App\Services\Rag\TextChunker;

it('keeps a short document as a single chunk', function () {
    $chunker = new TextChunker(maxWords: 220, overlapWords: 40);

    $text = "This is a short paragraph.\n\nIt has two parts, but both are tiny.";

    $chunks = $chunker->chunk($text);

    expect($chunks)->toHaveCount(1)
        ->and($chunks[0])->toContain('short paragraph')
        ->and($chunks[0])->toContain('two parts');
});

it('splits paragraphs across multiple chunks once the word budget is exceeded', function () {
    $chunker = new TextChunker(maxWords: 10, overlapWords: 3);

    $paragraphA = implode(' ', array_fill(0, 8, 'alpha'));
    $paragraphB = implode(' ', array_fill(0, 8, 'beta'));

    $chunks = $chunker->chunk($paragraphA."\n\n".$paragraphB);

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0])->toContain('alpha')
        ->and($chunks[1])->toContain('beta');
});

it('carries word overlap forward into the next chunk', function () {
    $chunker = new TextChunker(maxWords: 10, overlapWords: 3);

    $paragraphA = implode(' ', array_fill(0, 8, 'alpha'));
    $paragraphB = implode(' ', array_fill(0, 8, 'beta'));

    $chunks = $chunker->chunk($paragraphA."\n\n".$paragraphB);

    // The tail of paragraph A (overlap words) should appear at the start of chunk 2.
    expect($chunks[1])->toStartWith('alpha alpha alpha beta');
});

it('splits a single paragraph longer than the max word budget into overlapping windows', function () {
    $chunker = new TextChunker(maxWords: 10, overlapWords: 4);

    $words = array_map(fn ($i) => "word{$i}", range(1, 25));
    $text = implode(' ', $words);

    $chunks = $chunker->chunk($text);

    expect(count($chunks))->toBeGreaterThan(1);

    // Consecutive windows overlap by the configured overlap size.
    $firstWindowWords = explode(' ', $chunks[0]);
    $secondWindowWords = explode(' ', $chunks[1]);

    expect(array_slice($firstWindowWords, -4))->toBe(array_slice($secondWindowWords, 0, 4));
});

it('drops empty paragraphs and never returns blank chunks', function () {
    $chunker = new TextChunker;

    $chunks = $chunker->chunk("First paragraph.\n\n\n\n   \n\nSecond paragraph.");

    expect($chunks)->each->not->toBe('');
});
