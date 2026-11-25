# Lexical Scoring & Tokenization Engine

## Overview
Text analysis, inverted index scoring, and compression primitives. Implements the Robertson-Sparck Jones BM25 ranking function ($k_1 = 1.2, b = 0.75$), simple whitespace/punctuation tokenization with optional stopword filtering, and Variable-Byte (VByte) integer delta compression.

## Interface
- `Strata\Engine\Lexical\BM25Scorer`: Lexical term relevance scoring engine.
  - `public idf(int $totalDocs, int $docFreq): float`
  - `public scoreTerm(float $idf, int $termFreq, int $docLength, float $avgDocLength): float`
  - `public maxTermScore(float $idf): float`
- `Strata\Engine\Lexical\SimpleTokenizer`: Text analyzer emitting lowercased tokens.
  - `public tokenize(string $text): array`
- `Strata\Engine\Lexical\VariableByte`: VByte integer encoding and delta-compression for postings lists.
  - `public static encode(array $numbers): string`
  - `public static decode(string $bytes, int &$offset, int $count): array`
  - `public static encodeDeltas(array $docIds): string`
  - `public static decodeDeltas(string $bytes, int &$offset, int $count): array`

## Invariants
- `BM25Scorer::idf()` clamps negative IDF values to `0.0` when term frequency exceeds document count.
- `VariableByte::encodeDeltas()` requires strictly ascending sorted integer sequences; each delta must be $\ge 0$.
- High-bit flag (`0x80`) marks the terminal byte of each variable-byte integer sequence.

## Side Effects
- None. Stateless in-memory algorithms with no filesystem or network access.

## Verification
- Run: `./vendor/bin/phpunit tests/Unit/BM25ScorerTest.php tests/Unit/VariableByteTest.php`
