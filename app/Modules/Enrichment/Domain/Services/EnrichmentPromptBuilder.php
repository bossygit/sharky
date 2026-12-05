<?php

declare(strict_types=1);

namespace App\Modules\Enrichment\Domain\Services;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Enrichment\Domain\Contracts\WebSearchResult;

class EnrichmentPromptBuilder
{
    /** @param  list<WebSearchResult>  $sources */
    public function build(Product $product, array $sources): string
    {
        $brand = $product->brand?->name ?? 'Non renseignée';
        // Pas de prix dans le prompt : le modèle le recopiait dans les textes SEO (« Prix :
        // 2 880 FCFA »), qui devenaient faux au premier changement de prix. La fiche affiche
        // déjà le prix à jour.
        $description = trim(strip_tags((string) ($product->description_html ?: $product->short_description_html ?: '')));

        $sourcesBlock = '';
        foreach ($sources as $i => $source) {
            $sourcesBlock .= sprintf(
                "[%d] %s\n%s\n---\n",
                $i,
                $source->url,
                $source->excerpt ?: $source->title,
            );
        }

        return <<<PROMPT
PRODUIT : {$product->title}
MARQUE  : {$brand}
DESCRIPTION_ACTUELLE: {$description}

SOURCES COLLECTÉES (extraits) :
{$sourcesBlock}

SCHÉMA DE SORTIE (JSON uniquement) :
{
  "description_html": string|null,
  "features": [string],
  "faqs": [{"q": string, "a": string}],
  "meta_title": string,
  "meta_description": string,
  "evidence": [{"field": string, "source_index": number, "confidence": number}]
}

Règles : français (Congo), pas d'invention de specs numériques, evidence obligatoire par champ renseigné.
Aucun prix, montant, devise, promotion ni disponibilité dans AUCUN champ, même si une source en cite :
le prix est affiché à part sur la fiche et change.
PROMPT;
    }

    public function systemPrompt(): string
    {
        return <<<'SYSTEM'
Tu es un assistant qui structure des informations produit pour un site e-commerce
en français au Congo. Tu réponds UNIQUEMENT en JSON conforme au schéma fourni.
Chaque champ enrichi doit s'appuyer sur au moins une source citée dans "evidence".
Si tu n'as pas d'information fiable, mets null. N'invente JAMAIS de caractéristique
numérique, de poids, de dimension ou d'ingrédient. N'écris JAMAIS de prix, de
montant ni de devise : le site affiche le prix à jour séparément.
SYSTEM;
    }
}
