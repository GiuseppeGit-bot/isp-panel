<?php

namespace App\Services\Documents;

use InvalidArgumentException;

/**
 * Valutatore aritmetico minimale per i placeholder "calcolati" (l'equivalente
 * dei ruoli Costo/Canone/Sconto/Totale del vecchio sistema): supporta solo
 * + - * / ( ) e riferimenti ad altri placeholder per chiave (es.
 * "offer.monthly_price * (1 - quote.discount_percent / 100)"). Nessun
 * eval(): è un vero parser, non può eseguire altro che aritmetica.
 */
class SafeFormulaEvaluator
{
    /**
     * @param  array<string, float>  $variables
     */
    public function evaluate(string $formula, array $variables): float
    {
        $tokens = $this->tokenize($formula);
        $position = 0;
        $value = $this->parseExpression($tokens, $position, $variables);

        if ($position !== count($tokens)) {
            throw new InvalidArgumentException("Formula non valida: \"{$formula}\".");
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $formula): array
    {
        preg_match_all('/\d+\.\d+|\d+|[a-z][a-z0-9_.]*|[+\-*\/()]/i', $formula, $matches);

        return $matches[0];
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, float>  $variables
     */
    private function parseExpression(array $tokens, int &$position, array $variables): float
    {
        $value = $this->parseTerm($tokens, $position, $variables);

        while (isset($tokens[$position]) && in_array($tokens[$position], ['+', '-'], true)) {
            $operator = $tokens[$position++];
            $right = $this->parseTerm($tokens, $position, $variables);
            $value = $operator === '+' ? $value + $right : $value - $right;
        }

        return $value;
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, float>  $variables
     */
    private function parseTerm(array $tokens, int &$position, array $variables): float
    {
        $value = $this->parseFactor($tokens, $position, $variables);

        while (isset($tokens[$position]) && in_array($tokens[$position], ['*', '/'], true)) {
            $operator = $tokens[$position++];
            $right = $this->parseFactor($tokens, $position, $variables);
            if ($operator === '/') {
                if ((float) $right === 0.0) {
                    throw new InvalidArgumentException('Divisione per zero nella formula.');
                }
                $value /= $right;
            } else {
                $value *= $right;
            }
        }

        return $value;
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, float>  $variables
     */
    private function parseFactor(array $tokens, int &$position, array $variables): float
    {
        if (! isset($tokens[$position])) {
            throw new InvalidArgumentException('Formula incompleta.');
        }

        $token = $tokens[$position];

        if ($token === '-') {
            $position++;

            return -$this->parseFactor($tokens, $position, $variables);
        }

        if ($token === '(') {
            $position++;
            $value = $this->parseExpression($tokens, $position, $variables);
            if (($tokens[$position] ?? null) !== ')') {
                throw new InvalidArgumentException('Parentesi non bilanciate nella formula.');
            }
            $position++;

            return $value;
        }

        if (is_numeric($token)) {
            $position++;

            return (float) $token;
        }

        if (preg_match('/^[a-z][a-z0-9_.]*$/i', $token)) {
            $position++;
            if (! array_key_exists($token, $variables)) {
                throw new InvalidArgumentException("Il placeholder \"{$token}\" usato nella formula non ha un valore.");
            }

            return $variables[$token];
        }

        throw new InvalidArgumentException("Token inatteso nella formula: \"{$token}\".");
    }
}
