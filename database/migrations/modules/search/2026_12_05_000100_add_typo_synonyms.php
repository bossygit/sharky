<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fautes de frappe fréquentes sur des noms de marque. La recherche SQL ne fait pas de
 * correspondance approchée (seul Meilisearch tolère les fautes) : un synonyme les couvre.
 * - « maybeline » → Maybelline (catalogue nasande.cg) ;
 * - « cliquot » → Veuve Clicquot (vitrine vins).
 * Même fichier sur les deux lignes de produit : chaque synonyme est sans effet sur l'autre
 * catalogue.
 *
 * Un groupe déjà créé dans l'admin pour la marque est complété, jamais écrasé. Le retour
 * arrière ne retire que les fautes ajoutées ici.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> marque => fautes de frappe */
    private const TYPOS = [
        'maybelline' => ['maybeline'],
        'clicquot' => ['cliquot'],
    ];

    public function up(): void
    {
        foreach (self::TYPOS as $term => $typos) {
            $row = DB::table('search_synonyms')->where('term', $term)->first();

            if ($row === null) {
                DB::table('search_synonyms')->insert([
                    'term' => $term,
                    'synonyms' => json_encode($typos),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                continue;
            }

            $current = $this->decode($row->synonyms);
            $merged = array_values(array_unique([...$current, ...$typos]));
            if ($merged !== $current) {
                $this->save($row->id, $merged);
            }
        }
    }

    public function down(): void
    {
        foreach (self::TYPOS as $term => $typos) {
            $row = DB::table('search_synonyms')->where('term', $term)->first();
            if ($row === null) {
                continue;
            }

            $remaining = array_values(array_diff($this->decode($row->synonyms), $typos));
            if ($remaining === []) {
                DB::table('search_synonyms')->where('id', $row->id)->delete();
            } else {
                $this->save($row->id, $remaining);
            }
        }
    }

    /** @param list<string> $synonyms */
    private function save(int|string $id, array $synonyms): void
    {
        DB::table('search_synonyms')->where('id', $id)->update([
            'synonyms' => json_encode($synonyms),
            'updated_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function decode(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : $json;

        return is_array($list) ? array_values(array_map('strval', $list)) : [];
    }
};
