<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Nettoie le HTML des descriptions produit (SEC-03) avec une liste blanche.
 *
 * Conserve la mise en forme éditoriale (paragraphes, listes, titres, gras,
 * tableaux, liens http/https/mailto/tel) et supprime tout ce qui peut exécuter
 * du code ou détourner la page : scripts, gestionnaires d'événements (on*),
 * URLs javascript:, iframes, formulaires, attributs style.
 *
 * Mesure sur l'export Drupal (1 480 descriptions) : seules les balises
 * p, br, strong, li, span, ul, h2, h4 sont utilisées, sans attribut — toutes conservées.
 */
final class ProductHtmlSanitizer
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            // Texte et mise en forme
            ->allowElement('p')
            ->allowElement('br')
            ->allowElement('strong')
            ->allowElement('b')
            ->allowElement('em')
            ->allowElement('i')
            ->allowElement('u')
            ->allowElement('s')
            ->allowElement('sub')
            ->allowElement('sup')
            ->allowElement('span')
            ->allowElement('div')
            ->allowElement('blockquote')
            ->allowElement('hr')
            ->allowElement('pre')
            ->allowElement('code')
            // Titres (h1 est réservé au titre de la page : son contenu est gardé, la balise non)
            ->allowElement('h2')
            ->allowElement('h3')
            ->allowElement('h4')
            ->allowElement('h5')
            ->allowElement('h6')
            // Listes
            ->allowElement('ul')
            ->allowElement('ol')
            ->allowElement('li')
            // Tableaux (fiches techniques)
            ->allowElement('table')
            ->allowElement('thead')
            ->allowElement('tbody')
            ->allowElement('tfoot')
            ->allowElement('tr')
            ->allowElement('th', ['colspan', 'rowspan', 'scope'])
            ->allowElement('td', ['colspan', 'rowspan'])
            // Liens et images, schémas sûrs uniquement
            ->allowElement('a', ['href', 'title'])
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->allowElement('img', ['src', 'alt', 'width', 'height'])
            ->allowMediaSchemes(['https'])
            ->allowRelativeMedias()
            // Balises de structure inconnues : on garde le texte, pas la balise
            ->blockElement('h1')
            ->blockElement('font')
            ->blockElement('center')
            ->blockElement('section')
            ->blockElement('article')
            ->blockElement('header')
            ->blockElement('footer')
            ->blockElement('small')
            ->blockElement('mark')
            ->blockElement('figure')
            ->blockElement('figcaption')
            // Les descriptions peuvent être longues (colonne TEXT) : ne pas tronquer.
            ->withMaxInputLength(200_000);

        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function sanitize(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        if (trim($html) === '') {
            return $html;
        }

        return $this->sanitizer->sanitize($html);
    }
}
