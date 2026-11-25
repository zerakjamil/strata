# Strata Contracts

## Overview
Interface definitions and architectural contracts establishing extension points for embedding generation, vector dimensions, and text tokenization.

## Interface
- `Strata\Contracts\EmbeddingProvider`: Contract for dense vector embedding generators.
  - `public embed(string $text): array`
  - `public dimensions(): int`
- `Strata\Contracts\TokenizerInterface`: Contract for lexical text analyzers.
  - `public tokenize(string $text): array`

## Invariants
- `EmbeddingProvider::embed()` must return a float array whose element count matches `dimensions()`.
- `TokenizerInterface::tokenize()` must return an array of normalized string tokens.

## Side Effects
- None. Interface declarations only.

## Verification
- Run: `./vendor/bin/phpunit`
