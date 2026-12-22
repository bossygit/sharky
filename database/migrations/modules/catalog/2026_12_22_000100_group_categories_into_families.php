<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision du 22/12/2026 : les 47 rayons sont regroupés en 8 familles.
 *
 * Les familles sont des rayons existants (sauf « Alimentation bébé », créée ici) : aucune URL ne
 * change et aucun produit n'est déplacé. Un rayon déjà rangé dans l'admin n'est pas touché. Le
 * classement reste modifiable dans l'admin (Catégories → Catégorie parente, Ordre).
 */
return new class extends Migration
{
    private const BABY_FOOD = ['name' => 'Alimentation bébé', 'slug' => 'alimentation-bebe'];

    /** @var array<string, list<string>> famille => rayons, dans l'ordre d'affichage (slugs) */
    private const FAMILIES = [
        'visage' => ['creme', 'serum', 'gel', 'eau', 'lotion', 'fluide', 'baume', 'demaquillant', 'bouton-et-acne', 'stick-levres'],
        'peau' => ['lait', 'huile', 'glycerine', 'protection-soleil'],
        'cheveux' => ['shampoing', 'masque', 'demelant'],
        'hygiene' => ['savon', 'deodorants-et-parfums', 'hygiene-intime-et-corporelle', 'rasage', 'sexualite'],
        'bebe' => ['bebe-lait', 'bebe-creme', 'bebe-savon', 'bebe-shampoing', 'bebe-gel', 'bebe-huile', 'bebe-eau', 'bebe-poudre', 'lingette', 'sucette-tetine-et-biberon'],
        'alimentation-bebe' => ['produit-laitier', 'farine', 'repas', 'dessert'],
        'beaute' => ['vernis'],
        'sante-et-bien-etre' => ['the', 'huile-essentielle', 'covid'],
    ];

    public function up(): void
    {
        $hasBabyFood = DB::table('categories')->whereNull('deleted_at')
            ->whereIn('slug', self::FAMILIES[self::BABY_FOOD['slug']])->exists();
        if ($hasBabyFood && ! DB::table('categories')->where('slug', self::BABY_FOOD['slug'])->exists()) {
            DB::table('categories')->insert(self::BABY_FOOD + ['sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }

        $position = 0;
        foreach (self::FAMILIES as $family => $aisles) {
            $position++;
            $parent = DB::table('categories')->whereNull('deleted_at')->whereNull('parent_id')->where('slug', $family)->first();
            if ($parent === null) {
                continue;
            }

            DB::table('categories')->where('id', $parent->id)->where('sort_order', 0)->update(['sort_order' => $position]);
            foreach ($aisles as $i => $slug) {
                DB::table('categories')
                    ->where('slug', $slug)
                    ->whereNull('parent_id')
                    ->where('id', '!=', $parent->id)
                    ->update(['parent_id' => $parent->id]);
                DB::table('categories')->where('slug', $slug)->where('parent_id', $parent->id)
                    ->where('sort_order', 0)->update(['sort_order' => $i + 1]);
            }
        }
    }

    public function down(): void
    {
        $position = 0;
        foreach (self::FAMILIES as $family => $aisles) {
            $position++;
            $parentId = DB::table('categories')->where('slug', $family)->value('id');
            if ($parentId === null) {
                continue;
            }
            foreach ($aisles as $i => $slug) {
                $aisle = DB::table('categories')->where('slug', $slug)->where('parent_id', $parentId);
                (clone $aisle)->where('sort_order', $i + 1)->update(['sort_order' => 0]);
                $aisle->update(['parent_id' => null]);
            }
            DB::table('categories')->where('id', $parentId)->where('sort_order', $position)->update(['sort_order' => 0]);
        }

        // Retirée seulement si elle ne sert à rien d'autre (aucun produit ni rayon ajouté depuis).
        $babyFoodId = DB::table('categories')->where('slug', self::BABY_FOOD['slug'])->value('id');
        if ($babyFoodId !== null
            && ! DB::table('product_categories')->where('category_id', $babyFoodId)->exists()
            && ! DB::table('categories')->where('parent_id', $babyFoodId)->exists()) {
            DB::table('categories')->where('id', $babyFoodId)->delete();
        }
    }
};
