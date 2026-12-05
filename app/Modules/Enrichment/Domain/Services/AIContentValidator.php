<?php

declare(strict_types=1);

namespace App\Modules\Enrichment\Domain\Services;

class AIContentValidator
{
    /** Champs de texte publiés sur la fiche ou dans Google. */
    private const TEXT_FIELDS = ['description_html', 'features', 'faqs', 'meta_title', 'meta_description'];

    /**
     * Prix : montant suivi d'une devise (« 2 880 FCFA », « 9,90 € », « 15 euros »), devise
     * suivie d'un montant (« € 9 », « XAF 3000 »), ou libellé « Prix : ». « /u » active les
     * classes Unicode : \s couvre les espaces insécables des montants formatés en français.
     */
    private const PRICE_PATTERN = '/\d[\d\s.,]*\s*(?:f\.?\s?cfa\b|francs?\s+cfa\b|xaf\b|€|eur(?:os?)?\b|\$|usd\b|dollars?\b)'
        .'|(?:€|\$|\bxaf|\bf\.?\s?cfa)\s*\d'
        .'|\bprix\s*:/iu';

    /** @return list<string> */
    public function validate(array $payload): array
    {
        $issues = [];

        if (isset($payload['meta_title']) && is_string($payload['meta_title']) && mb_strlen($payload['meta_title']) > 60) {
            $issues[] = 'meta_title dépasse 60 caractères.';
        }

        if (isset($payload['meta_description']) && is_string($payload['meta_description'])) {
            $len = mb_strlen($payload['meta_description']);
            if ($len < 80 || $len > 160) {
                $issues[] = 'meta_description hors plage recommandée (80-160).';
            }
        }

        if (isset($payload['features']) && is_array($payload['features'])) {
            $count = count($payload['features']);
            if ($count < 3 || $count > 7) {
                $issues[] = 'features doit contenir 3 à 7 éléments.';
            }
        }

        foreach (['probablement', 'généralement', 'peut-être'] as $marker) {
            $blob = json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '';
            if (stripos($blob, $marker) !== false) {
                $issues[] = 'Marqueur de flou détecté : '.$marker;
            }
        }

        if (isset($payload['description_html']) && is_string($payload['description_html'])) {
            if (preg_match('/\[[^\]]+\]\(https?:\/\//', $payload['description_html'])) {
                $issues[] = 'Liens markdown interdits dans description_html.';
            }
        }

        // Le prix change : écrit dans un texte, il deviendrait faux. Signalé au relecteur
        // (avertissements de la page de relecture), sans rien retirer automatiquement.
        $withPrice = array_values(array_filter(
            self::TEXT_FIELDS,
            fn (string $field) => isset($payload[$field]) && $this->mentionsPrice($payload[$field]),
        ));
        if ($withPrice !== []) {
            $issues[] = 'Prix détecté dans '.implode(', ', $withPrice).' : à retirer, le prix est affiché à part et peut changer.';
        }

        return $issues;
    }

    private function mentionsPrice(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->mentionsPrice($item)) {
                    return true;
                }
            }

            return false;
        }

        if (! is_string($value)) {
            return false;
        }

        $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match(self::PRICE_PATTERN, $text) === 1;
    }
}
