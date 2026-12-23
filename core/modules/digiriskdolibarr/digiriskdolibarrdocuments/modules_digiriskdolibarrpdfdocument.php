<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 * or see https://www.gnu.org/
 */

/**
 * \file    core/modules/digiriskdolibarr/digiriskdolibarrdocuments/modules_digiriskdolibarrpdfdocument.php
 * \ingroup digiriskdolibarr
 * \brief   Classe parente des modeles PDF natifs batis sur les chiffres du document unique.
 *
 *          Deux documents en heritent : le mode d'emploi du DU et la presentation CSE. Ils lisent les
 *          memes donnees - les risques valides de l'entite, leur cotation, le plan d'actions, le
 *          perimetre RPS - et partagent la meme palette et les memes primitives de dessin, seule
 *          leur mise en page differe. loadDigiriskStatistics() est le point d'entree de ces
 *          donnees : tout y est agrege une seule fois, les modeles ne requetent plus.
 *
 *          Parti pris graphique : pas de bandeau plein ni de quadrillage. Les titres sont poses
 *          par la typographie et un court trait d'accent, les tableaux ne gardent que leurs
 *          filets horizontaux, les cartes et les pastilles ont des angles arrondis. Les couleurs
 *          de cotation restent celles du module : elles portent du sens, pas de la decoration.
 */

// Load Saturne libraries
dol_include_once('/saturne/core/modules/saturne/modules_saturne.php');
dol_include_once('/saturne/lib/dolibarr.lib.php');

require_once __DIR__ . '/../../../../lib/digiriskdolibarr_digiriskstandard.lib.php';

/**
 * Classe parente des modeles PDF du document unique.
 */
abstract class ModelePDFDigiriskDolibarrDocument extends SaturneDocumentModel
{
    /**
     * @var DoliDB Database handler
     */
    public $db;

    /**
     * @var string Model name
     */
    public $name;

    /**
     * @var string Model description (short text)
     */
    public $description;

    /**
     * @var string Module
     */
    public string $module = 'digiriskdolibarr';

    /**
     * @var string Orientation de la page, 'P' portrait ou 'L' paysage
     */
    protected string $orientation = 'P';

    /**
     * @var array Bleu Digirisk #0067A6, couleur principale des documents
     */
    protected array $accent = [0, 103, 166];

    /**
     * @var array Vert Digirisk, couleur secondaire
     */
    protected array $accentAlt = [20, 148, 132];

    /**
     * @var array Rouge des alertes
     */
    protected array $accentWarn = [214, 69, 65];

    /**
     * @var array Encre des titres et des nombres
     */
    protected array $ink = [23, 32, 43];

    /**
     * @var array Encre du texte courant
     */
    protected array $inkSoft = [84, 96, 108];

    /**
     * @var array Encre des libelles secondaires et des entetes de colonne
     */
    protected array $inkMuted = [138, 148, 160];

    /**
     * @var array Gris des filets
     */
    protected array $rule = [226, 231, 236];

    /**
     * @var array Fond des cartes et des lignes paires
     */
    protected array $surface = [247, 249, 251];

    /**
     * @var array Couleur pleine de chaque niveau de cotation, celles de Risk::$cotations
     */
    protected array $levelBg = [
        1 => [214, 221, 228],
        2 => [240, 169, 55],
        3 => [214, 69, 65],
        4 => [38, 42, 48]
    ];

    /**
     * @var array Couleur du texte ecrit sur la couleur pleine du niveau
     */
    protected array $levelText = [
        1 => [55, 66, 78],
        2 => [60, 38, 0],
        3 => [255, 255, 255],
        4 => [255, 255, 255]
    ];

    /**
     * @var array Encre d'une pastille douce de niveau, sur le fond teinte correspondant
     */
    protected array $levelSoftText = [
        1 => [74, 85, 96],
        2 => [142, 92, 0],
        3 => [168, 36, 33],
        4 => [38, 42, 48]
    ];

    /**
     * Bande basse reservee au pied de page, en mm. Le contenu s'arrete au dessus, le pied
     * s'ecrit dedans : c'est ce qui garantit qu'ils ne se chevauchent jamais.
     */
    const FOOTER_BAND = 16;

    /**
     * Marge interne horizontale d'une cellule de tableau, en mm. Sans bordure verticale, c'est
     * elle qui separe les colonnes : la reduire recolle les textes.
     */
    const CELL_PAD = 2.4;

    /**
     * Air ajoute au dessus et au dessous du texte d'une ligne de tableau, en mm.
     */
    const ROW_PAD = 3.2;

    /**
     * Rayon des angles arrondis des cartes, en mm.
     */
    const CARD_RADIUS = 2.4;

    /**
     * Marge interne des cartes, en mm.
     */
    const CARD_PAD = 5;

    /**
     * Hauteur d'une ligne de texte courant, en mm.
     */
    const LINE = 4.5;

    /**
     * Hauteur maximale, en mm, d'un picto dessine dans une cellule de tableau.
     */
    const MAX_IMAGE_HEIGHT = 9;

    /**
     * Marge interne horizontale d'une cellule de tableau, en mm. Sans bordure verticale, c'est
     * elle qui separe les colonnes.
     */
    const GRID_PAD_X = 2.2;

    /**
     * Marge interne verticale d'une cellule de tableau, en mm.
     */
    const GRID_PAD_Y = 1.8;

    /**
     * Interligne, en multiple du corps de la police.
     */
    const LINE_SPACING = 1.3;

    /**
     * Largeur minimale d'une pastille de tableau, en mm : un "1" seul reste une pastille.
     */
    const CHIP_MIN_WIDTH = 7;

    /**
     * @var array Couleurs des familles de danger, reprises de la roue des principes de
     *            prevention. Elles tournent : le referentiel compte plus de familles que de
     *            couleurs, et deux familles voisines dans un diagramme restent distinctes.
     */
    protected array $categoryColors = [
        [214, 69, 65],
        [232, 125, 55],
        [240, 176, 60],
        [120, 166, 70],
        [20, 148, 132],
        [61, 158, 160],
        [0, 103, 166],
        [110, 92, 165],
        [186, 84, 140]
    ];

    /**
     * @var array Color of a finished action
     */
    protected array $doneColor = [46, 150, 90];

    /**
     * @var string Texte de gauche du pied de page
     */
    protected string $footerText = '';

    /**
     * @var float Taille de police du pied de page
     */
    protected float $footerFontSize = 7.5;

    /**
     * @var int Premiere page a recevoir un pied de page. La couverture d'une presentation ne se
     *          numerote pas, elle la fait commencer a 2.
     */
    protected int $footerFirstPage = 1;

    /**
     * @var array|null Groupes d'exposition de l'entite, leurs parts dans les GP/UT et l'effectif de l'entreprise, lus
     *                 une fois pour l'organisation (#5837, #5933)
     */
    protected ?array $exposureData = null;

    /**
     * @var array|null Perimetre et evaluations RPS de l'entite, lus une fois pour les tableaux, les compteurs et le
     *                 detail (#5879) : voir loadPsychosocialLines()
     */
    protected ?array $psychosocialLines = null;

    /**
     * @var string Reglage qui imprime les actions terminees, propre a chaque document
     */
    protected string $showTaskDoneConst = 'DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_SHOW_TASK_DONE';

    /**
     * @var bool Taire le responsable des actions, quel que soit le reglage : un document remis hors de Dolibarr ne
     *           nomme personne
     */
    protected bool $hideTaskResponsible = false;

    /**
     * Groupes d'exposition de l'entite, leurs parts dans les GP/UT et l'effectif de l'entreprise, base des personnes
     * presentes : lus au premier appel, relus si le meme modele sert a une autre entite.
     *
     * @return array ['entity', 'groups', 'shares', 'nbEmployees']
     * @throws Exception
     */
    protected function loadExposureData(): array
    {
        global $conf;

        if (($this->exposureData['entity'] ?? null) !== (int) $conf->entity) {
            require_once __DIR__ . '/../../../../lib/digiriskdolibarr_exposuregroup.lib.php';
            require_once __DIR__ . '/../../../../class/digiriskelement.class.php';
            require_once __DIR__ . '/../../../../class/evaluator.class.php';

            $groups             = digiriskdolibarr_exposuregroup_fetch_all($this->db);
            $this->exposureData = [
                'entity'      => (int) $conf->entity,
                'groups'      => $groups,
                'shares'      => empty($groups) ? [] : digiriskdolibarr_exposuregroup_fetch_shares($this->db),
                'nbEmployees' => (int) ((new Evaluator($this->db))->getNbEmployees()['nbemployees'] ?? 0)
            ];
        }

        return $this->exposureData;
    }

    /**
     * Effectif expose d'un GP/UT sur une ligne, sous son nom dans l'organisation (#5837) : vide quand aucun groupe
     * d'exposition n'y travaille, rien ne s'affiche alors.
     *
     * @param  int       $elementId   GP/UT
     * @param  Translate $outputLangs Lang object
     * @return string                 « Effectif expose : 3,5 (Agents de collecte : 25 % de 12 pers., soit 3) »
     * @throws Exception
     */
    protected function exposureLine(int $elementId, Translate $outputLangs): string
    {
        $data = $this->loadExposureData();

        return digiriskdolibarr_exposuregroup_element_line($elementId, $data['groups'], $data['shares'], $outputLangs);
    }

    /**
     * Effectif d'un GP/UT, sous son nom dans l'organisation : les personnes presentes (#5541, #5933), puis l'effectif
     * expose de ses groupes d'exposition (#5837), une ligne chacun. Vide quand aucun des deux n'est renseigne.
     *
     * @param  DigiriskElement $element     GP/UT
     * @param  Translate       $outputLangs Lang object
     * @return string                       « Personnes presentes : 25 % de l'effectif, soit 3 personne(s) sur 12 »
     * @throws Exception
     */
    protected function headcountLines(DigiriskElement $element, Translate $outputLangs): string
    {
        $lines = [];

        $peoplePresent = $element->getPeoplePresentText($this->loadExposureData()['nbEmployees'], $outputLangs);
        if ($peoplePresent !== '') {
            $lines[] = $outputLangs->transnoentities('PeoplePercentageLine', $peoplePresent);
        }

        $exposureLine = $this->exposureLine((int) $element->id, $outputLangs);
        if ($exposureLine !== '') {
            $lines[] = $exposureLine;
        }

        return implode("\n", $lines);
    }

    /**
     * Repartition des groupes d'exposition sur les GP/UT actifs, comme l'onglet Groupes d'exposition de la societe la
     * montre (#5933) : un groupe sous 100 % n'est pas entierement reparti.
     *
     * @return array Groupes, dans l'ordre de leur libelle : ['label', 'nbPeople', 'totalShare',
     *               'state' => complete|partial|over]
     * @throws Exception
     */
    protected function exposureGroupSpread(): array
    {
        $data   = $this->loadExposureData();
        $groups = $data['groups'];
        if (empty($groups)) {
            return [];
        }

        $digiriskElement  = new DigiriskElement($this->db);
        $activeElements   = $digiriskElement->getActiveDigiriskElements();
        $activeElementIds = is_array($activeElements) ? $activeElements : [];
        $totals           = digiriskdolibarr_exposuregroup_total_shares($groups, $data['shares'], $activeElementIds);

        $spread = [];
        foreach ($groups as $group) {
            $spread[] = [
                'label'      => (string) $group->label,
                'nbPeople'   => (int) $group->nb_people,
                'totalShare' => $totals[$group->rowid],
                'state'      => digiriskdolibarr_exposuregroup_share_state($totals[$group->rowid])
            ];
        }

        return $spread;
    }

    /**
     * Couleurs de la pastille de repartition d'un groupe, celles de l'onglet Groupes d'exposition
     * (css/scss/page/_page-exposuregroup.scss) : vert reparti, orange en dessous, rouge au-dela.
     *
     * @param  string $state complete, partial ou over
     * @return array         ['fill' => [r, g, b], 'color' => [r, g, b]]
     */
    protected function exposureShareColors(string $state): array
    {
        $colors = [
            'complete' => ['fill' => [220, 252, 231], 'color' => [22, 101, 52]],
            'partial'  => ['fill' => [255, 243, 205], 'color' => [138, 109, 29]],
            'over'     => ['fill' => [254, 226, 226], 'color' => [153, 27, 27]]
        ];

        return $colors[$state] ?? $colors['partial'];
    }

    /**
     * Constructor.
     *
     * @param  DoliDB $db                  Database handler
     * @param  string $moduleNameLowerCase Module name
     * @param  string $objectDocumentType  Object document type
     */
    public function __construct(DoliDB $db, string $moduleNameLowerCase = 'digiriskdolibarr', string $objectDocumentType = 'riskassessmentdocument')
    {
        parent::__construct($db, $moduleNameLowerCase, $objectDocumentType);

        $this->type    = 'pdf';
        $this->height  = 5;
        $this->version = '1.0.0';
    }

    /**
     * Largeur utile de la page.
     *
     * @param  TCPDF $pdf PDF handler
     * @return float      Largeur entre les marges
     */
    protected function contentWidth($pdf): float
    {
        return $pdf->GetPageWidth() - $this->marge_gauche - $this->marge_droite;
    }

    /**
     * Eclaircit une couleur vers le blanc.
     *
     * Les fonds teintes sont calcules plutot que fixes : une pastille douce reste ainsi liee a
     * la couleur pleine de son niveau, meme si cette derniere change.
     *
     * @param  array $color Couleur de depart
     * @param  float $ratio Part de blanc, de 0 a 1
     * @return array        Couleur eclaircie
     */
    protected function tint(array $color, float $ratio): array
    {
        return [
            (int) round($color[0] + ((255 - $color[0]) * $ratio)),
            (int) round($color[1] + ((255 - $color[1]) * $ratio)),
            (int) round($color[2] + ((255 - $color[2]) * $ratio))
        ];
    }

    /**
     * Ouvre une nouvelle page.
     *
     * Le pied n'est pas pose ici : TCPDF ouvre aussi des pages tout seul quand un texte long
     * depasse, et ces pages la ne passeraient jamais par cette methode. Il est ecrit en une passe
     * finale sur toutes les pages, par writeFooter().
     *
     * @param  TCPDF $pdf PDF handler
     * @return void
     */
    protected function newPage($pdf)
    {
        $pdf->AddPage($this->orientation);
        $pdf->SetY($this->marge_haute);
    }

    /**
     * Ajoute une page si le bloc a venir ne tient pas sur la page courante.
     *
     * @param  TCPDF $pdf          PDF handler
     * @param  float $neededHeight Hauteur necessaire
     * @return void
     */
    protected function checkPageBreak($pdf, float $neededHeight)
    {
        $usable = $pdf->getPageHeight() - $this->marge_haute - $pdf->getBreakMargin();

        // Un bloc plus haut qu'une page debordera quoi qu'il arrive : le repousser ne ferait que
        // laisser une page blanche derriere lui
        if ($neededHeight >= $usable) {
            return;
        }

        // Deja en haut d'une page : rien a gagner a en ajouter une
        if ($pdf->GetY() <= $this->marge_haute + 1) {
            return;
        }

        if ($pdf->GetY() + $neededHeight + $pdf->getBreakMargin() > $pdf->getPageHeight()) {
            $this->newPage($pdf);
        }
    }

    /**
     * Garantit qu'il reste la place demandee sur la page courante, en en ouvrant une nouvelle
     * sinon. A utiliser avant tout bloc dessine a coordonnees imposees : sans cela le bloc
     * ecrit par dessus le pied de page.
     *
     * @param  TCPDF $pdf          PDF handler
     * @param  float $neededHeight Hauteur necessaire
     * @return void
     */
    protected function reserveSpace($pdf, float $neededHeight)
    {
        $available = $pdf->getPageHeight() - $pdf->getBreakMargin() - $pdf->GetY();

        if ($available < $neededHeight) {
            $this->newPage($pdf);
        }
    }

    /**
     * Filet horizontal fin, sur toute la largeur utile.
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  float $y     Ordonnee
     * @param  float $width Epaisseur du trait
     * @param  array $color Couleur, le gris des filets par defaut
     * @return void
     */
    protected function hairline($pdf, float $y, float $width = 0.2, array $color = [])
    {
        $color = $color ?: $this->rule;

        $pdf->SetDrawColor($color[0], $color[1], $color[2]);
        $pdf->SetLineWidth($width);
        $pdf->Line($this->marge_gauche, $y, $pdf->GetPageWidth() - $this->marge_droite, $y);
        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor($this->rule[0], $this->rule[1], $this->rule[2]);
    }

    /**
     * Carte a angles arrondis, sans bordure.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  float $x      Abscisse
     * @param  float $y      Ordonnee
     * @param  float $width  Largeur
     * @param  float $height Hauteur
     * @param  array $fill   Couleur de fond
     * @param  float $radius Rayon des angles
     * @return void
     */
    protected function card($pdf, float $x, float $y, float $width, float $height, array $fill, float $radius = self::CARD_RADIUS)
    {
        $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
        $pdf->RoundedRect($x, $y, $width, $height, $radius, '1111', 'F');
    }

    /**
     * Pastille arrondie portant un texte court : une cotation, un niveau de risque.
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  float  $x      Abscisse
     * @param  float  $y      Ordonnee
     * @param  float  $width  Largeur
     * @param  float  $height Hauteur
     * @param  string $text   Texte
     * @param  array  $fill   Couleur de fond
     * @param  array  $ink    Couleur du texte
     * @param  float  $size   Taille de police
     * @return void
     */
    protected function pill($pdf, float $x, float $y, float $width, float $height, string $text, array $fill, array $ink, float $size)
    {
        $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
        $pdf->RoundedRect($x, $y, $width, $height, min($height / 2, 2.8), '1111', 'F');

        $pdf->SetFont('', 'B', $size);
        $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
        $pdf->SetXY($x, $y);
        $pdf->Cell($width, $height, $text, 0, 0, 'C');
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Surtitre : libelle court en capitales espacees, au dessus d'un titre.
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  float  $x     Abscisse
     * @param  float  $y     Ordonnee
     * @param  float  $width Largeur
     * @param  string $text  Texte
     * @param  float  $size  Taille de police
     * @param  array  $color Couleur, l'encre secondaire par defaut
     * @return void
     */
    protected function kicker($pdf, float $x, float $y, float $width, string $text, float $size, array $color = [])
    {
        $color = $color ?: $this->inkMuted;

        $pdf->SetFont('', 'B', $size - 2.5);
        $pdf->setFontSpacing(0.6);
        $pdf->SetTextColor($color[0], $color[1], $color[2]);
        $pdf->SetXY($x, $y);
        $pdf->Cell($width, 4.5, dol_strtoupper($text), 0, 0, 'L');
        $pdf->setFontSpacing(0);
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Titre de section : un court trait d'accent, le titre, un filet.
     *
     * Le bandeau plein d'avant pesait sur chaque page ; ici c'est la typographie qui hierarchise
     * et le trait de couleur qui signale le debut de section.
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  string $title  Titre
     * @param  float  $size   Taille de police
     * @param  float  $needed Hauteur a reserver sous le titre, pour qu'il n'ouvre pas une
     *                        section en bas de page avec son contenu en page suivante
     * @return void
     */
    protected function sectionTitle($pdf, string $title, float $size, float $needed = 42)
    {
        $this->checkPageBreak($pdf, $needed);

        $pdf->Ln(4);
        $y = $pdf->GetY();

        $pdf->SetFillColor($this->accent[0], $this->accent[1], $this->accent[2]);
        $pdf->RoundedRect($this->marge_gauche, $y, 11, 1.3, 0.65, '1111', 'F');

        $pdf->SetFont('', 'B', $size + 3);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($this->marge_gauche, $y + 3.4);
        $pdf->Cell($this->contentWidth($pdf), 7, $title, 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $this->hairline($pdf, $pdf->GetY() + 0.5);
        $pdf->SetXY($this->marge_gauche, $pdf->GetY() + 3);
    }

    /**
     * Paragraphe de texte courant.
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  string $text  Texte
     * @param  float  $size  Taille de police
     * @param  string $style Style de police
     * @param  array  $color Couleur du texte, l'encre courante par defaut
     * @return void
     */
    protected function paragraph($pdf, string $text, float $size, string $style = '', array $color = [])
    {
        if (!dol_strlen($text)) {
            return;
        }

        $color  = $color ?: $this->inkSoft;
        $height = $pdf->getNumLines($text, $this->contentWidth($pdf)) * $this->height;
        $this->checkPageBreak($pdf, $height);

        $pdf->SetFont('', $style, $size);
        $pdf->SetTextColor($color[0], $color[1], $color[2]);
        $pdf->SetX($this->marge_gauche);
        $pdf->MultiCell($this->contentWidth($pdf), $this->height, $text, 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(1.5);
    }

    /**
     * Tableau sans quadrillage : entete en capitales, lignes separees par un filet, une ligne
     * sur deux posee sur un fond tres clair.
     *
     * $rows est une liste de lignes, chaque ligne une liste de cellules. Une cellule est une
     * chaine ou ['text' => string, 'align' => 'L|C|R', 'bold' => bool, 'color' => [r, g, b]],
     * ou encore ['pill' => true, 'text' => string, 'fill' => [r, g, b], 'color' => [r, g, b]]
     * pour une pastille arrondie centree dans sa colonne. Une ligne marquee '_next' (un intertitre)
     * ne termine jamais une page : elle passe a la suivante avec la ligne qu'elle annonce.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $header Entetes, chaines ou ['text' => string, 'align' => string]
     * @param  array $rows   Lignes
     * @param  array $widths Largeurs de colonnes
     * @param  float $size   Taille de police
     * @param  bool  $zebra  Poser un fond clair une ligne sur deux
     * @return void
     */
    protected function table($pdf, array $header, array $rows, array $widths, float $size, bool $zebra = true)
    {
        if (empty($rows)) {
            return;
        }

        $textSize   = $size - 1;
        $totalWidth = array_sum($widths);

        $rows = array_values($rows);
        if (!empty($rows[0]['_next']) && isset($rows[1])) {
            $this->checkPageBreak($pdf, $this->tableHeaderHeight($pdf, $header, $widths, $size) + $this->tableRowHeight($pdf, $rows[0], $widths, $textSize) + $this->tableRowHeight($pdf, $rows[1], $widths, $textSize));
        } elseif (!empty($header)) {
            // L'entete ne termine jamais une page : il passe a la suivante avec sa premiere ligne, dans la limite d'une
            // ligne raisonnable, au lieu d'y etre repete
            $this->checkPageBreak($pdf, $this->tableHeaderHeight($pdf, $header, $widths, $size) + min($this->tableRowHeight($pdf, $rows[0], $widths, $textSize), 30));
        }
        if (!empty($header)) {
            $this->drawTableHeader($pdf, $header, $widths, $size);
        }

        foreach ($rows as $index => $cells) {
            $maxHeight = $this->tableRowHeight($pdf, $cells, $widths, $textSize);
            if (!empty($cells['_next']) && isset($rows[$index + 1])) {
                $this->checkPageBreak($pdf, $maxHeight + $this->tableRowHeight($pdf, $rows[$index + 1], $widths, $textSize));
            }

            // Une ligne plus haute que la page ne tiendra nulle part : la laisser deborder plutot
            // que d'ouvrir indefiniment des pages devant elle
            $this->checkPageBreak($pdf, $maxHeight);
            if (!empty($header) && $pdf->GetY() <= $this->marge_haute + 1) {
                $this->drawTableHeader($pdf, $header, $widths, $size);
            }

            $y = $pdf->GetY();

            if ($zebra && ($index % 2) === 1) {
                $this->card($pdf, $this->marge_gauche, $y, $totalWidth, $maxHeight, $this->surface, 1.2);
            }

            $x = $this->marge_gauche;
            foreach ($cells as $column => $cellData) {
                if (!isset($widths[$column])) {
                    continue;
                }

                $isArray = is_array($cellData);

                if ($isArray && !empty($cellData['pill'])) {
                    $this->drawCellPill($pdf, $x, $y, $widths[$column], $maxHeight, $cellData, $size);
                    $x += $widths[$column];
                    continue;
                }

                if ($isArray && isset($cellData['image'])) {
                    // Largeur et hauteur toutes deux imposees, avec fitbox : sans largeur
                    // maximale un picto grandit avec la ligne et deborde sur la colonne voisine
                    if (dol_strlen($cellData['image']) && is_readable($cellData['image'])) {
                        $imageHeight = min($maxHeight - 2, self::MAX_IMAGE_HEIGHT);
                        $imageWidth  = min($widths[$column] - (2 * self::CELL_PAD), $imageHeight);
                        $pdf->Image($cellData['image'], $x + (($widths[$column] - $imageWidth) / 2), $y + (($maxHeight - $imageHeight) / 2), $imageWidth, $imageHeight, '', '', '', false, 300, '', false, false, 0, 'CM');
                    }
                    $x += $widths[$column];
                    continue;
                }

                $text  = $isArray ? ($cellData['text'] ?? '') : $cellData;
                $align = ($isArray && !empty($cellData['align'])) ? $cellData['align'] : 'L';
                $bold  = $isArray && !empty($cellData['bold']);
                // Une cellule en gras porte l'entree de sa ligne : elle prend l'encre des titres,
                // le reste du tableau reste en encre de texte courant
                $color = ($isArray && !empty($cellData['color'])) ? $cellData['color'] : ($bold ? $this->ink : $this->inkSoft);

                $pdf->SetFont('', $bold ? 'B' : '', $textSize);
                $pdf->SetTextColor($color[0], $color[1], $color[2]);
                $pdf->MultiCell($widths[$column] - (2 * self::CELL_PAD), $this->height, (string) $text, 0, $align, false, 0, $x + self::CELL_PAD, $y, true, 0, false, true, $maxHeight, 'M');
                $pdf->SetTextColor(0, 0, 0);

                $x += $widths[$column];
            }

            $pdf->SetXY($this->marge_gauche, $y + $maxHeight);
            $this->hairline($pdf, $y + $maxHeight);
        }

        $pdf->Ln(3);
    }

    /**
     * Hauteur d'une ligne de table() : celle de sa cellule la plus haute, mesuree police posee, getNumLines() rendant
     * un nombre de lignes pour la police courante.
     *
     * @param  TCPDF $pdf      PDF handler
     * @param  array $cells    Cellules de la ligne
     * @param  array $widths   Largeurs de colonnes
     * @param  float $textSize Taille de police du texte des cellules
     * @return float           Hauteur en mm
     */
    protected function tableRowHeight($pdf, array $cells, array $widths, float $textSize): float
    {
        $maxHeight = $this->height + self::ROW_PAD;
        foreach ($cells as $column => $cellData) {
            if (!isset($widths[$column]) || (is_array($cellData) && !empty($cellData['pill']))) {
                continue;
            }
            if (is_array($cellData) && isset($cellData['image'])) {
                $maxHeight = max($maxHeight, self::MAX_IMAGE_HEIGHT + self::ROW_PAD);
                continue;
            }
            $text = is_array($cellData) ? ($cellData['text'] ?? '') : $cellData;
            $pdf->SetFont('', (is_array($cellData) && !empty($cellData['bold'])) ? 'B' : '', $textSize);
            $maxHeight = max($maxHeight, ($pdf->getNumLines((string) $text, $widths[$column] - (2 * self::CELL_PAD)) * $this->height) + self::ROW_PAD);
        }

        return $maxHeight;
    }

    /**
     * Pastille d'une cellule de tableau, centree dans sa colonne.
     *
     * @param  TCPDF $pdf       PDF handler
     * @param  float $x         Abscisse de la colonne
     * @param  float $y         Ordonnee de la ligne
     * @param  float $columnWidth Largeur de la colonne
     * @param  float $rowHeight Hauteur de la ligne
     * @param  array $cellData  Cellule ['text', 'fill', 'color']
     * @param  float $size      Taille de police
     * @return void
     */
    protected function drawCellPill($pdf, float $x, float $y, float $columnWidth, float $rowHeight, array $cellData, float $size)
    {
        $text      = (string) ($cellData['text'] ?? '');
        $height    = 6.4;
        $available = $columnWidth - (2 * self::CELL_PAD);

        // Une pastille ne se replie pas sur deux lignes : la police retrecit jusqu'a ce que le
        // libelle tienne dans la colonne, faute de quoi Cell le couperait en plein mot
        $fontSize = $size - 2;
        $pdf->SetFont('', 'B', $fontSize);
        while ($fontSize > 5 && $pdf->GetStringWidth($text) > ($available - 5)) {
            $fontSize -= 0.5;
            $pdf->SetFont('', 'B', $fontSize);
        }

        $width = min($available, max(11, $pdf->GetStringWidth($text) + 6));

        $this->pill(
            $pdf,
            $x + (($columnWidth - $width) / 2),
            $y + (($rowHeight - $height) / 2),
            $width,
            $height,
            $text,
            $cellData['fill'] ?? $this->levelBg[1],
            $cellData['color'] ?? $this->levelText[1],
            $fontSize
        );
    }

    /**
     * Ligne d'entete d'un tableau, repetee en haut de chaque page.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $header Entetes
     * @param  array $widths Largeurs de colonnes
     * @param  float $size   Taille de police
     * @return void
     */
    protected function drawTableHeader($pdf, array $header, array $widths, float $size)
    {
        $y      = $pdf->GetY();
        $layout = $this->tableHeaderLayout($pdf, $header, $widths, $size);
        $height = $layout['height'];

        $pdf->setFontSpacing(0.2);
        $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);

        $x = $this->marge_gauche;
        foreach ($layout['cells'] as $column => $cell) {
            $inner = $widths[$column] - (2 * self::CELL_PAD);
            $pdf->SetFont('', 'B', $cell['size']);

            if (count($cell['lines']) === 1) {
                $pdf->SetXY($x + self::CELL_PAD, $y);
                $pdf->Cell($inner, $height, $cell['lines'][0], 0, 0, $cell['align']);
            } else {
                // Les lignes d'un entete replie sont centrees, ensemble, dans la hauteur de l'entete
                $lineHeight = $this->tableHeaderLineHeight($cell['size']);
                $top        = $y + (($height - (count($cell['lines']) * $lineHeight)) / 2);
                foreach ($cell['lines'] as $index => $line) {
                    $pdf->SetXY($x + self::CELL_PAD, $top + ($index * $lineHeight));
                    $pdf->Cell($inner, $lineHeight, $line, 0, 0, $cell['align'], false, '', 0, true);
                }
            }
            $x += $widths[$column];
        }

        $pdf->setFontSpacing(0);
        $pdf->SetTextColor(0, 0, 0);

        $this->hairline($pdf, $y + $height + 0.3, 0.45, $this->ink);
        $pdf->SetXY($this->marge_gauche, $y + $height + 1.1);
    }

    /**
     * Place prise par la ligne d'entete d'un tableau de table(), filet compris.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $header Entetes
     * @param  array $widths Largeurs de colonnes
     * @param  float $size   Taille de police
     * @return float         Hauteur en mm, 0 pour un tableau sans entete
     */
    protected function tableHeaderHeight($pdf, array $header, array $widths, float $size): float
    {
        if (empty($header)) {
            return 0;
        }

        return $this->tableHeaderLayout($pdf, $header, $widths, $size)['height'] + 1.1;
    }

    /**
     * Met en lignes les entetes d'un tableau de table().
     *
     * Sans bordure verticale, rien n'arrete un entete trop long : Cell le laisserait deborder sur les colonnes
     * voisines. Un entete tient sur une ligne tant que sa police, en retrecissant jusqu'a 4,5 points, l'y fait
     * tenir. Un entete plus long, le nom d'une unite de travail en tete de colonne par exemple, se replie entre
     * ses mots, jamais au milieu d'un mot, dans sa taille de depart : sa police ne retrecit que si son mot le plus
     * long ne tient pas dans la colonne.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $header Entetes, chaines ou ['text' => string, 'align' => string]
     * @param  array $widths Largeurs de colonnes
     * @param  float $size   Taille de police
     * @return array         ['cells' => [colonne => ['lines' => string[], 'size' => float, 'align' => string]], 'height' => mm,
     *                       sans le filet]
     */
    protected function tableHeaderLayout($pdf, array $header, array $widths, float $size): array
    {
        $pdf->setFontSpacing(0.2);

        $cells      = [];
        $textHeight = 0;
        foreach ($header as $column => $label) {
            $isArray = is_array($label);
            $text    = dol_strtoupper((string) ($isArray ? ($label['text'] ?? '') : $label));
            $inner   = ($widths[$column] ?? 0) - (2 * self::CELL_PAD);
            $start   = $size - 3;

            $fontSize = $start;
            $pdf->SetFont('', 'B', $fontSize);
            while ($fontSize > 4.5 && $pdf->GetStringWidth($text) > $inner) {
                $fontSize -= 0.5;
                $pdf->SetFont('', 'B', $fontSize);
            }

            $lines = [$text];
            if ($pdf->GetStringWidth($text) > $inner) {
                $words    = preg_split('/\s+/', trim($text));
                $fontSize = $start;
                $pdf->SetFont('', 'B', $fontSize);
                foreach ($words as $word) {
                    while ($fontSize > 4.5 && $pdf->GetStringWidth($word) > $inner) {
                        $fontSize -= 0.25;
                        $pdf->SetFont('', 'B', $fontSize);
                    }
                }

                $lines = [];
                $line  = '';
                foreach ($words as $word) {
                    $candidate = ($line === '') ? $word : $line . ' ' . $word;
                    if ($line !== '' && $pdf->GetStringWidth($candidate) > $inner) {
                        $lines[] = $line;
                        $line    = $word;
                    } else {
                        $line = $candidate;
                    }
                }
                $lines[] = $line;
            }

            $cells[$column] = ['lines' => $lines, 'size' => $fontSize, 'align' => ($isArray && !empty($label['align'])) ? $label['align'] : 'L'];
            $textHeight     = max($textHeight, count($lines) * $this->tableHeaderLineHeight($fontSize));
        }

        $pdf->setFontSpacing(0);

        // Un entete d'une ligne garde la hauteur de toujours, un entete replie l'agrandit
        return ['cells' => $cells, 'height' => max(6.5, $textHeight + 2.2)];
    }

    /**
     * Hauteur d'une ligne d'un entete replie.
     *
     * @param  float $fontSize Taille de police de l'entete
     * @return float           Hauteur en mm
     */
    protected function tableHeaderLineHeight(float $fontSize): float
    {
        return $fontSize * 0.3528 * 1.25;
    }

    /**
     * Tuile de chiffre cle : un trait d'accent, un grand nombre, son libelle, sur une carte.
     *
     * Dessinee a coordonnees imposees : les tuiles d'une rangee doivent rester alignees, la
     * rupture automatique en renverrait une sur la page suivante. C'est a statTileRow() de
     * reserver la place.
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  float  $x      Abscisse
     * @param  float  $y      Ordonnee
     * @param  float  $width  Largeur
     * @param  float  $height Hauteur
     * @param  string $value  Valeur affichee en grand
     * @param  string $label  Libelle sous la valeur
     * @param  array  $color      Couleur du trait d'accent
     * @param  float  $size       Taille de police de reference
     * @param  int    $labelLines Nombre de lignes de libelle a prevoir, 0 pour celui du libelle :
     *                            les tuiles d'une meme rangee passent le plus grand, sans quoi
     *                            leurs nombres ne sont pas a la meme hauteur
     * @return void
     */
    protected function statTile($pdf, float $x, float $y, float $width, float $height, string $value, string $label, array $color, float $size, int $labelLines = 0)
    {
        $this->card($pdf, $x, $y, $width, $height, $this->surface);

        // Le bloc trait + nombre + libelle est centre dans la carte plutot que cale en haut :
        // les tuiles d'une diapositive sont bien plus hautes que celles d'une page A4, et le
        // contenu y flottait sous le bord superieur
        $innerWidth = $width - 10;
        $lineHeight = $this->height - 1;

        $pdf->SetFont('', '', $size - 1);
        $labelLines = max(1, $labelLines, $pdf->getNumLines($label, $innerWidth));
        $valueHeight = ($size + 10) * 0.42;
        $blockHeight = 1.2 + 2.6 + $valueHeight + 1.5 + ($labelLines * $lineHeight);
        $top         = $y + max(4, ($height - $blockHeight) / 2);

        $pdf->SetFillColor($color[0], $color[1], $color[2]);
        $pdf->RoundedRect($x + 5, $top, 8, 1.2, 0.6, '1111', 'F');

        $valueY = $top + 3.8;
        $pdf->SetFont('', 'B', $size + 10);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($x + 5, $valueY);
        $pdf->Cell($innerWidth, $valueHeight, $value, 0, 0, 'L');

        // La hauteur maximale laissee au libelle ne retranche aucune marge : MultiCell deduit
        // encore son propre padding, et une zone calculee au plus juste coupait a la premiere
        // ligne un libelle comme "du plan d'actions realise"
        $labelY = $valueY + $valueHeight + 1.5;
        $pdf->SetFont('', '', $size - 1);
        $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
        $pdf->MultiCell($innerWidth, $lineHeight, $label, 0, 'L', false, 1, $x + 5, $labelY, true, 0, false, true, max($this->height, $y + $height - $labelY), 'T');

        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Rangee de tuiles de chiffres cles, reparties sur toute la largeur utile.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $tiles  Tuiles ['value' => string, 'label' => string, 'color' => array]
     * @param  float $height Hauteur des tuiles
     * @param  float $size   Taille de police de reference
     * @return void
     */
    protected function statTileRow($pdf, array $tiles, float $height, float $size)
    {
        if (empty($tiles)) {
            return;
        }

        $this->reserveSpace($pdf, $height + 5);

        $gap        = 5;
        $count      = count($tiles);
        $width      = ($this->contentWidth($pdf) - (($count - 1) * $gap)) / $count;
        $y          = $pdf->GetY();
        $x          = $this->marge_gauche;
        $labelLines = $this->tileLabelLines($pdf, array_column($tiles, 'label'), $width, $size);

        foreach ($tiles as $tile) {
            $this->statTile($pdf, $x, $y, $width, $height, (string) $tile['value'], (string) $tile['label'], $tile['color'] ?? $this->accent, $size, $labelLines);
            $x += $width + $gap;
        }

        $pdf->SetXY($this->marge_gauche, $y + $height + 5);
    }

    /**
     * Plus grand nombre de lignes des libelles d'une rangee de tuiles.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $labels Libelles des tuiles
     * @param  float $width  Largeur d'une tuile
     * @param  float $size   Taille de police de reference
     * @return int           Nombre de lignes du libelle le plus long
     */
    protected function tileLabelLines($pdf, array $labels, float $width, float $size): int
    {
        $pdf->SetFont('', '', $size - 1);

        $lines = 1;
        foreach ($labels as $label) {
            $lines = max($lines, $pdf->getNumLines((string) $label, $width - 10));
        }

        return $lines;
    }

    /**
     * Barres horizontales arrondies d'une serie de valeurs.
     *
     * La barre la plus longue occupe toute la largeur disponible : c'est une comparaison entre
     * les lignes, pas une mesure absolue, le nombre est donc ecrit au bout de chaque barre.
     *
     * @param  TCPDF $pdf        PDF handler
     * @param  array $bars       Barres ['label' => string, 'value' => int, 'color' => array]
     * @param  float $labelWidth Largeur reservee aux libelles
     * @param  float $size       Taille de police
     * @param  float $barHeight  Hauteur d'une barre
     * @return void
     */
    protected function barChart($pdf, array $bars, float $labelWidth, float $size, float $barHeight = 7)
    {
        if (empty($bars)) {
            return;
        }

        $max = 0;
        foreach ($bars as $bar) {
            $max = max($max, (int) $bar['value']);
        }

        $valueWidth = 14;
        $trackWidth = $this->contentWidth($pdf) - $labelWidth - $valueWidth;
        if ($trackWidth <= 0) {
            return;
        }

        $this->reserveSpace($pdf, (count($bars) * ($barHeight + 2.5)) + 4);

        $thickness = $barHeight - 2.5;
        foreach ($bars as $bar) {
            $value = (int) $bar['value'];
            $color = $bar['color'] ?? $this->accent;
            $y     = $pdf->GetY();

            // Le picto de la famille, quand il y en a un, tient lieu de puce devant le libelle
            $textX = $this->marge_gauche;
            if (!empty($bar['image']) && is_readable($bar['image'])) {
                $pictoSize = min($barHeight, 7);
                $pdf->Image($bar['image'], $textX, $y + (($barHeight - $pictoSize) / 2), $pictoSize, $pictoSize, '', '', '', false, 300, '', false, false, 0, 'CM');
                $textX += $pictoSize + 2.5;
            }

            $pdf->SetFont('', '', $size - 1);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->SetXY($textX, $y);
            $pdf->Cell($labelWidth - ($textX - $this->marge_gauche), $barHeight, (string) $bar['label'], 0, 0, 'L');

            // Rail tres clair : il donne l'echelle, sans lui une barre courte ne se lit pas
            $this->card($pdf, $this->marge_gauche + $labelWidth, $y + 1.2, $trackWidth, $thickness, $this->tint($color, 0.9), $thickness / 2);

            // Une valeur non nulle garde un trait visible : une barre de 0 mm se lirait comme
            // une absence de donnee alors que le nombre, lui, n'est pas nul
            if ($value > 0 && $max > 0) {
                $this->card($pdf, $this->marge_gauche + $labelWidth, $y + 1.2, max($thickness, $trackWidth * $value / $max), $thickness, $color, $thickness / 2);
            }

            $pdf->SetFont('', 'B', $size - 1);
            $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->SetXY($this->marge_gauche + $labelWidth + $trackWidth, $y);
            $pdf->Cell($valueWidth, $barHeight, (string) $value, 0, 0, 'R');

            $pdf->SetXY($this->marge_gauche, $y + $barHeight + 2.5);
        }

        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(1);
    }

    /**
     * Repartition des cotations : un segment arrondi par niveau, separes par un intervalle.
     *
     * Les segments sont detaches plutot qu'accoles : une barre empilee d'un seul tenant ne peut
     * pas avoir ses quatre extremites arrondies, et les parts les plus faibles s'y perdaient.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  array     $counts      Nombre de risques par niveau, indexe de 1 a 4
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  float     $height      Hauteur des segments
     * @return void
     */
    protected function stackedLevelBar($pdf, array $counts, Translate $outputLangs, float $size, float $height = 10)
    {
        $total = array_sum($counts);
        if ($total <= 0) {
            return;
        }

        $this->reserveSpace($pdf, $height + 14);

        $gap       = 2;
        $minWidth  = 5;
        $width     = $this->contentWidth($pdf);
        $y         = $pdf->GetY();
        $filled    = array_filter($counts);
        $available = $width - ((count($filled) - 1) * $gap);

        // Un segment trop etroit disparait : il garde une largeur plancher, reprise au segment
        // le plus large pour que la rangee tienne toujours dans la largeur utile
        $segments = [];
        foreach ($filled as $level => $count) {
            $segments[$level] = max($minWidth, $available * $count / $total);
        }
        $overflow = array_sum($segments) - $available;
        if ($overflow > 0) {
            $widest            = array_search(max($segments), $segments, true);
            $segments[$widest] = max($minWidth, $segments[$widest] - $overflow);
        }

        $x = $this->marge_gauche;
        foreach ($segments as $level => $segment) {
            $fill = $this->levelBg[$level] ?? $this->levelBg[1];
            $this->card($pdf, $x, $y, $segment, $height, $fill, min($height / 2, 3));

            // Le pourcentage n'est ecrit dans le segment que s'il y tient
            if ($segment >= 16) {
                $pdf->SetFont('', 'B', $size - 1);
                $ink = $this->levelText[$level] ?? $this->ink;
                $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
                $pdf->SetXY($x, $y);
                $pdf->Cell($segment, $height, round($counts[$level] * 100 / $total) . ' %', 0, 0, 'C');
            }

            $x += $segment + $gap;
        }

        // Legende : les quatre niveaux, y compris ceux a zero, pour que le lecteur sache que le
        // niveau existe et qu'il est vide
        $legendWidth = $width / 4;
        $legendY     = $y + $height + 3;
        $legendX     = $this->marge_gauche;
        foreach ([1, 2, 3, 4] as $level) {
            $fill = $this->levelBg[$level];
            $this->card($pdf, $legendX, $legendY + 1.5, 3.2, 3.2, $fill, 1.6);
            $pdf->SetFont('', '', $size - 1.5);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->SetXY($legendX + 5, $legendY);
            $pdf->Cell($legendWidth - 5, 6, $outputLangs->transnoentities($this->levelLabelKey($level)) . ' : ' . (int) ($counts[$level] ?? 0), 0, 0, 'L');
            $legendX += $legendWidth;
        }

        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetXY($this->marge_gauche, $legendY + 9);
    }

    /**
     * Anneau de repartition : un secteur par valeur, un trou au centre portant le total.
     *
     * Un anneau dit la part de chaque niveau d'un coup d'oeil la ou une barre demande de
     * comparer des longueurs, et il occupe la hauteur disponible au lieu d'une bande.
     *
     * @param  TCPDF  $pdf         PDF handler
     * @param  float  $cx          Abscisse du centre
     * @param  float  $cy          Ordonnee du centre
     * @param  float  $radius      Rayon exterieur
     * @param  array  $slices      Secteurs ['value' => int, 'color' => array]
     * @param  string $centerValue Valeur inscrite au centre
     * @param  string $centerLabel Libelle inscrit sous la valeur
     * @param  float  $size        Taille de police
     * @return void
     */
    protected function donut($pdf, float $cx, float $cy, float $radius, array $slices, string $centerValue, string $centerLabel, float $size)
    {
        $total = 0;
        foreach ($slices as $slice) {
            $total += max(0, (int) $slice['value']);
        }
        if ($total <= 0) {
            return;
        }

        // Les secteurs sont separes par un filet blanc : sans lui deux niveaux voisins de
        // teintes proches se lisent comme un seul
        $pdf->SetDrawColor(255, 255, 255);
        $pdf->SetLineWidth(0.7);

        $angle = 0;
        foreach ($slices as $slice) {
            $value = max(0, (int) $slice['value']);
            if ($value <= 0) {
                continue;
            }

            $sweep = 360 * $value / $total;
            $color = $slice['color'] ?? $this->accent;
            $pdf->SetFillColor($color[0], $color[1], $color[2]);

            // Un secteur unique couvre le tour complet : PieSector ne sait pas tracer un arc de
            // 360 degres, c'est un disque qu'il faut dessiner
            if ($sweep >= 359.9) {
                $pdf->Circle($cx, $cy, $radius, 0, 360, 'F');
            } else {
                $pdf->PieSector($cx, $cy, $radius, $angle, $angle + $sweep, 'FD');
            }

            $angle += $sweep;
        }

        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor($this->rule[0], $this->rule[1], $this->rule[2]);

        $pdf->SetFillColor(255, 255, 255);
        $pdf->Circle($cx, $cy, $radius * 0.62, 0, 360, 'F');

        // Les hauteurs de la valeur et du libelle suivent leur corps : des hauteurs fixes
        // faisaient chevaucher le nombre et son libelle sur les diapositives, ou la police
        // de reference est plus grande que sur une page A4
        $valueHeight = ($size + 7) * 0.3528 * 1.15;
        $labelHeight = ($size - 2) * 0.3528 * 1.3;
        $top         = $cy - (($valueHeight + $labelHeight) / 2);

        $pdf->SetFont('', 'B', $size + 7);
        $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetXY($cx - $radius, $top);
        $pdf->Cell($radius * 2, $valueHeight, $centerValue, 0, 0, 'C', false, '', 0, false, 'T', 'M');

        $pdf->SetFont('', '', $size - 2);
        $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
        $pdf->SetXY($cx - $radius, $top + $valueHeight);
        $pdf->Cell($radius * 2, $labelHeight, $centerLabel, 0, 0, 'C', false, '', 0, false, 'T', 'M');

        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Legende verticale d'un anneau : une pastille, un libelle, une valeur alignee a droite.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  float $x      Abscisse
     * @param  float $y      Ordonnee
     * @param  float $width  Largeur
     * @param  array $items  Entrees ['label' => string, 'value' => string, 'color' => array]
     * @param  float $size   Taille de police
     * @param  float $rowGap Hauteur d'une entree
     * @return float         Ordonnee du bas de la legende
     */
    protected function legend($pdf, float $x, float $y, float $width, array $items, float $size, float $rowGap = 7): float
    {
        foreach ($items as $item) {
            $color = $item['color'] ?? $this->accent;

            $this->card($pdf, $x, $y + 1.6, 3.4, 3.4, $color, 1.7);

            $pdf->SetFont('', '', $size - 1);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->SetXY($x + 6, $y);
            $pdf->Cell($width - 22, $rowGap - 1, (string) $item['label'], 0, 0, 'L');

            $pdf->SetFont('', 'B', $size - 1);
            $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->SetXY($x + $width - 16, $y);
            $pdf->Cell(16, $rowGap - 1, (string) $item['value'], 0, 0, 'R');

            $y += $rowGap;
        }

        $pdf->SetTextColor(0, 0, 0);

        return $y;
    }

    /**
     * Encadre de mise en avant : fond teinte, filet de couleur a gauche, un titre et des lignes.
     *
     * Il sert a dire ce que les chiffres voisins veulent dire, en une phrase par ligne. Les
     * lignes sont calculees par les modeles a partir des donnees, pas ecrites en dur.
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  float  $x     Abscisse
     * @param  float  $y     Ordonnee
     * @param  float  $width Largeur
     * @param  string $title Titre de l'encadre
     * @param  array  $lines Lignes de texte, ou ['text' => string, 'sub' => true] en retrait
     * @param  float  $size  Taille de police
     * @param  array  $color Couleur du filet et du titre
     * @return float         Ordonnee du bas de l'encadre
     */
    protected function calloutBox($pdf, float $x, float $y, float $width, string $title, array $lines, float $size, array $color = []): float
    {
        $color      = $color ?: $this->accent;
        $innerWidth = $width - 16;
        $lineHeight = $this->height;

        // Une ligne est un texte, ou ['text' => string, 'sub' => true] pour une sous-puce en
        // retrait : les conditions d'une phrase qui les annonce ne se lisent pas au meme niveau
        // qu'elle
        $items = [];
        foreach ($lines as $line) {
            $isSub   = is_array($line) && !empty($line['sub']);
            $items[] = ['text' => (string) (is_array($line) ? ($line['text'] ?? '') : $line), 'indent' => $isSub ? 6 : 0];
        }

        // La hauteur se mesure avant de peindre le fond : un encadre dessine a hauteur fixe
        // laisse un vide sous un texte court et tronque un texte long
        $pdf->SetFont('', '', $size - 1);
        $textHeight = 0;
        foreach ($items as $item) {
            $textHeight += max(1, $pdf->getNumLines($item['text'], $innerWidth - $item['indent'])) * $lineHeight;
            $textHeight += 1.5;
        }
        $height = 9 + $textHeight + 4;

        $this->card($pdf, $x, $y, $width, $height, $this->tint($color, 0.93));
        $this->card($pdf, $x, $y, 1.8, $height, $color, 0.9);

        $this->kicker($pdf, $x + 7, $y + 4, $width - 14, $title, $size, $color);

        $lineY = $y + 11;
        foreach ($items as $item) {
            if ($item['indent'] > 0) {
                $this->card($pdf, $x + 7 + $item['indent'], $lineY + 2.3, 2.6, 0.9, $color, 0.45);
            } else {
                $this->card($pdf, $x + 7, $lineY + 1.8, 2.2, 2.2, $color, 1.1);
            }

            $pdf->SetFont('', '', $size - 1);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->MultiCell($innerWidth - $item['indent'], $lineHeight, $item['text'], 0, 'L', false, 1, $x + 12 + $item['indent'], $lineY, true, 0, false, true, 0, 'T');

            $lineY = $pdf->GetY() + 1.5;
        }

        $pdf->SetTextColor(0, 0, 0);

        return $y + $height;
    }

    /**
     * Grille de cartes : un surtitre ou une pastille, un titre, un texte et des puces.
     *
     * Une carte est ['title' => string, 'text' => string, 'lines' => string[], 'badge' => string,
     * 'kicker' => string, 'color' => [r, g, b]]. Les cartes d'une meme rangee prennent la hauteur
     * de la plus haute : la rangee se lit comme un bloc.
     *
     * @param  TCPDF $pdf     PDF handler
     * @param  array $cards   Cartes
     * @param  int   $columns Nombre de colonnes
     * @param  float $size    Taille de police
     * @param  bool  $tinted  Fond teinte de la couleur de la carte plutot que gris clair
     * @return void
     */
    protected function cardGrid($pdf, array $cards, int $columns, float $size, bool $tinted = false)
    {
        $gap       = 4;
        $width     = $this->contentWidth($pdf);
        $cardWidth = ($width - (($columns - 1) * $gap)) / $columns;
        $inner     = $cardWidth - (2 * self::CARD_PAD);

        foreach (array_chunk($cards, $columns) as $row) {
            $rowHeight = 0;
            foreach ($row as $card) {
                $rowHeight = max($rowHeight, $this->cardHeight($pdf, $card, $inner, $size));
            }

            $this->reserveSpace($pdf, $rowHeight + $gap);

            $y = $pdf->GetY();
            $x = $this->marge_gauche;
            foreach ($row as $card) {
                $this->drawCard($pdf, $card, $x, $y, $cardWidth, $rowHeight, $size, $tinted);
                $x += $cardWidth + $gap;
            }

            $pdf->SetXY($this->marge_gauche, $y + $rowHeight + $gap);
        }
    }

    /**
     * Hauteur d'une carte, mesuree police posee.
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  array $card  Carte
     * @param  float $inner Largeur utile de la carte
     * @param  float $size  Taille de police
     * @return float        Hauteur
     */
    protected function cardHeight($pdf, array $card, float $inner, float $size): float
    {
        $height = (2 * self::CARD_PAD) + 2.5;

        if (!empty($card['badge'])) {
            $height += 11;
        } elseif (!empty($card['kicker'])) {
            $height += 6;
        }
        if (!empty($card['title'])) {
            $pdf->SetFont('', 'B', $size + 0.5);
            $height += ($pdf->getNumLines($card['title'], $inner) * 5.2) + 1.5;
        }
        if (!empty($card['text'])) {
            $pdf->SetFont('', '', $size - 1);
            $height += $pdf->getNumLines($card['text'], $inner) * self::LINE;
        }
        foreach ($card['lines'] ?? [] as $line) {
            $pdf->SetFont('', '', $size - 1);
            $height += ($pdf->getNumLines($line, $inner - 5) * self::LINE) + 1.2;
        }

        return $height;
    }

    /**
     * Dessine une carte de la grille.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  array $card   Carte
     * @param  float $x      Abscisse
     * @param  float $y      Ordonnee
     * @param  float $width  Largeur
     * @param  float $height Hauteur
     * @param  float $size   Taille de police
     * @param  bool  $tinted Fond teinte de la couleur de la carte
     * @return void
     */
    protected function drawCard($pdf, array $card, float $x, float $y, float $width, float $height, float $size, bool $tinted)
    {
        $color = $card['color'] ?? $this->accent;
        $inner = $width - (2 * self::CARD_PAD);
        $left  = $x + self::CARD_PAD;

        $this->card($pdf, $x, $y, $width, $height, $tinted ? $this->tint($color, 0.92) : $this->surface);

        $cursor = $y + self::CARD_PAD;
        if (!empty($card['badge'])) {
            // Pastille ronde : une lettre de critere, un numero d'etape
            $pdf->SetFillColor($color[0], $color[1], $color[2]);
            $pdf->Circle($left + 4.5, $cursor + 4.5, 4.5, 0, 360, 'F');
            $pdf->SetFont('', 'B', $size + 1);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetXY($left, $cursor);
            $pdf->Cell(9, 9, $card['badge'], 0, 0, 'C');
            $cursor += 11;
        } else {
            $pdf->SetFillColor($color[0], $color[1], $color[2]);
            $pdf->RoundedRect($left, $cursor, 9, 1.3, 0.65, '1111', 'F');
            $cursor += 3;
            if (!empty($card['kicker'])) {
                $this->kicker($pdf, $left, $cursor, $inner, $card['kicker'], $size, $color);
                $cursor += 6;
            }
        }

        if (!empty($card['title'])) {
            $pdf->SetFont('', 'B', $size + 0.5);
            $pdf->SetTextColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->MultiCell($inner, 5.2, $card['title'], 0, 'L', false, 1, $left, $cursor, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY() + 1.5;
        }
        if (!empty($card['text'])) {
            $pdf->SetFont('', '', $size - 1);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->MultiCell($inner, self::LINE, $card['text'], 0, 'L', false, 1, $left, $cursor, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY();
        }
        foreach ($card['lines'] ?? [] as $line) {
            $this->card($pdf, $left + 0.5, $cursor + 1.6, 1.8, 1.8, $color, 0.9);
            $pdf->SetFont('', '', $size - 1);
            $pdf->SetTextColor($this->inkSoft[0], $this->inkSoft[1], $this->inkSoft[2]);
            $pdf->MultiCell($inner - 5, self::LINE, $line, 0, 'L', false, 1, $left + 5, $cursor, true, 0, false, true, 0, 'T');
            $cursor = $pdf->GetY() + 1.2;
        }

        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Chemin du picto d'une famille de danger.
     *
     * @param  Risk   $risk     Instance servant a lire le referentiel
     * @param  object $riskLine Risque
     * @return string           Chemin complet du picto, vide s'il est introuvable
     */
    protected function categoryPictoPath(Risk $risk, $riskLine): string
    {
        $picto = $risk->getDangerCategory($riskLine, $riskLine->type ?? 'risk');
        if (empty($picto) || $picto === -1) {
            return '';
        }

        $path = dol_buildpath('/digiriskdolibarr/img/categorieDangers/' . $picto . '.png', 0);

        return is_readable($path) ? $path : '';
    }

    /**
     * Chemin du picto d'une famille de danger, connue par sa seule position.
     *
     * getDangerCategory() resout le picto depuis la propriete category de l'objet qu'on lui
     * passe : un diagramme, qui ne manipule que des positions, lui en fabrique un.
     *
     * @param  Risk   $risk     Instance servant a lire le referentiel
     * @param  int    $position Position de la famille
     * @return string           Chemin complet du picto, vide s'il est introuvable
     */
    protected function categoryPictoByPosition(Risk $risk, int $position): string
    {
        $holder           = new stdClass();
        $holder->category = $position;
        $holder->type     = 'risk';

        return $this->categoryPictoPath($risk, $holder);
    }

    /**
     * Cellule de picto de famille de danger.
     *
     * @param  string $path Chemin du picto
     * @return array        Cellule de tableau
     */
    protected function pictoCell(string $path): array
    {
        return ['image' => $path, 'text' => ''];
    }

    /**
     * Couleur attribuee a une famille de danger, par son rang d'affichage.
     *
     * @param  int   $rank Rang dans la liste affichee
     * @return array       Couleur
     */
    protected function categoryColor(int $rank): array
    {
        return $this->categoryColors[$rank % count($this->categoryColors)];
    }

    /**
     * Cle de traduction du libelle d'un niveau de cotation.
     *
     * @param  int    $level Niveau de 1 a 4
     * @return string        Cle de traduction
     */
    protected function levelLabelKey(int $level): string
    {
        $keys = [1 => 'GreyRisk', 2 => 'OrangeRisk', 3 => 'RedRisk', 4 => 'BlackRisk'];

        return $keys[$level] ?? 'GreyRisk';
    }

    /**
     * Pied de page.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  object    $object      Objet imprime
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @return void
     */
    protected function _pagefooter($pdf, $object, $outputLangs, $size)
    {
        $this->writeFooter($pdf);
    }

    /**
     * Pose le pied sur toutes les pages, une fois le contenu ecrit.
     *
     * En une passe finale plutot qu'au fil de l'eau : TCPDF ouvre des pages de lui-meme quand un
     * texte long depasse, et ces pages n'auraient sinon ni pied ni numero. Le nombre total de
     * pages n'est de toute facon connu qu'ici, TCPDI ne supportant pas AliasNbPages.
     *
     * @param  TCPDF $pdf PDF handler
     * @return void
     */
    protected function writeFooter($pdf)
    {
        if (empty($this->footerText)) {
            return;
        }

        $currentPage = $pdf->getPage();
        $currentY    = $pdf->GetY();
        $totalPages  = $pdf->getNumPages();
        $halfWidth   = $this->contentWidth($pdf) / 2;

        for ($page = $this->footerFirstPage; $page <= $totalPages; $page++) {
            $pdf->setPage($page);
            // Le pied s'ecrit dans la bande basse, sous le seuil de rupture : sans couper la
            // rupture automatique son Cell serait reporte en haut de la page suivante. A recouper
            // apres chaque setPage, qui restaure les reglages memorises de la page.
            $pdf->SetAutoPageBreak(false);

            $baseY = $pdf->getPageHeight() - 12;
            $this->hairline($pdf, $baseY);

            $pdf->SetFont('', '', $this->footerFontSize);
            $pdf->SetTextColor($this->inkMuted[0], $this->inkMuted[1], $this->inkMuted[2]);
            $pdf->SetXY($this->marge_gauche, $baseY + 1.5);
            $pdf->Cell($halfWidth, 5, $this->footerText, 0, 0, 'L');
            $pdf->Cell($halfWidth, 5, $page . ' / ' . $totalPages, 0, 0, 'R');

            $this->decorateFooter($pdf, $page, $totalPages);
        }

        $pdf->SetTextColor(0, 0, 0);

        // Rendre la main sur la position d'avant la passe : laisser le curseur dans la bande
        // basse ferait ouvrir une page blanche des le retour de la rupture automatique
        $pdf->setPage($currentPage);
        $pdf->SetXY($this->marge_gauche, $currentY);
        $pdf->SetAutoPageBreak(true, self::FOOTER_BAND);
    }

    /**
     * Ornement ajoute au pied d'une page, apres son texte. Sans effet par defaut.
     *
     * @param  TCPDF $pdf        PDF handler
     * @param  int   $page       Page courante
     * @param  int   $totalPages Nombre total de pages
     * @return void
     */
    protected function decorateFooter($pdf, int $page, int $totalPages)
    {
    }

    /**
     * Instancie et configure le PDF, premiere page ouverte.
     *
     * @param  object    $object      Objet imprime
     * @param  Translate $outputLangs Lang object
     * @param  string    $subject     Sujet du document
     * @return TCPDF                  PDF handler
     */
    protected function openPdf($object, Translate $outputLangs, string $subject)
    {
        return $this->setupPdf(pdf_getInstance($this->format), $outputLangs, $subject);
    }

    /**
     * Configure le PDF et ouvre sa premiere page.
     *
     * pdf_getInstance() est typee TCPDF|TCPDI et PHPStan ne scanne pas TCPDI : le PDF arrive
     * ici en mixed, comme dans drawTable() de Saturne, sans quoi chaque appel de methode
     * remonte comme fait sur une classe inconnue.
     *
     * @param  mixed     $pdf         PDF handler, une instance de TCPDF
     * @param  Translate $outputLangs Lang object
     * @param  string    $subject     Sujet du document
     * @return TCPDF                  PDF handler
     */
    protected function setupPdf($pdf, Translate $outputLangs, string $subject)
    {
        global $user;

        $size = pdf_getPDFFontSize($outputLangs) + 1;

        if (class_exists('TCPDF')) {
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
        }

        $pdf->SetFont(pdf_getPDFFont($outputLangs));
        $pdf->Open();
        $pdf->SetDrawColor($this->rule[0], $this->rule[1], $this->rule[2]);
        $pdf->SetLineWidth(0.2);
        $pdf->SetTitle($outputLangs->convToOutputCharset($subject));
        $pdf->SetSubject($outputLangs->convToOutputCharset($subject));
        $pdf->SetCreator('Dolibarr ' . DOL_VERSION);
        $pdf->SetAuthor($outputLangs->convToOutputCharset($user->getFullName($outputLangs)));
        $pdf->SetMargins($this->marge_gauche, $this->marge_haute, $this->marge_droite);
        $pdf->setPageOrientation($this->orientation, 1, self::FOOTER_BAND);
        $pdf->SetAutoPageBreak(1, self::FOOTER_BAND);

        $pdf->AddPage($this->orientation);
        $pdf->SetFont(pdf_getPDFFont($outputLangs), '', $size);

        return $pdf;
    }

    /**
     * Logo de la societe, pose a l'endroit demande.
     *
     * @param  TCPDF  $pdf    PDF handler
     * @param  object $object Objet imprime
     * @param  float  $x      Abscisse
     * @param  float  $y      Ordonnee
     * @param  float  $height   Hauteur du logo
     * @param  float  $maxWidth Largeur a ne pas depasser, 0 pour aucune : un logo tres allonge
     *                          est alors reduit pour tenir dans la largeur
     * @return float            Largeur du logo dessine, 0 s'il n'y en a pas
     */
    protected function companyLogo($pdf, $object, float $x, float $y, float $height = 12, float $maxWidth = 0): float
    {
        $logo = $this->companyLogoPath($object);
        if (empty($logo)) {
            return 0;
        }

        [$width, $height] = $this->companyLogoSize($logo, $height, $maxWidth);
        $pdf->Image($logo, $x, $y, $width, $height);

        return $width;
    }

    /**
     * Chemin du logo de la societe.
     *
     * @param  object $object Objet imprime
     * @return string         Chemin lisible, vide s'il n'y a pas de logo a imprimer
     */
    protected function companyLogoPath($object): string
    {
        global $mysoc;

        if (getDolGlobalString('PDF_DISABLE_MYCOMPANY_LOGO') || empty($mysoc->logo)) {
            return '';
        }

        $logoDir = getMultidirOutput($object, 'mycompany') ?: '';
        $logo    = getDolGlobalInt('MAIN_PDF_USE_LARGE_LOGO') ? $logoDir . '/logos/' . $mysoc->logo : $logoDir . '/logos/thumbs/' . $mysoc->logo_small;

        return is_readable($logo) ? $logo : '';
    }

    /**
     * Dimensions d'impression du logo, proportions respectees.
     *
     * @param  string $logo     Chemin du logo
     * @param  float  $height   Hauteur voulue
     * @param  float  $maxWidth Largeur a ne pas depasser, 0 pour aucune
     * @return array            [largeur, hauteur]
     */
    protected function companyLogoSize(string $logo, float $height, float $maxWidth = 0): array
    {
        $imageSize = @getimagesize($logo);
        $width     = !empty($imageSize[1]) ? $height * $imageSize[0] / $imageSize[1] : $height;

        if ($maxWidth > 0 && $width > $maxWidth) {
            $height = $height * $maxWidth / $width;
            $width  = $maxWidth;
        }

        return [$width, $height];
    }

    /**
     * Cellule de cotation d'un risque, sous forme de pastille pleine.
     *
     * @param  string $cotation Cotation, telle que la rend Risk::getCotationLabel()
     * @param  int    $level    Niveau de 1 a 4
     * @return array            Cellule de tableau
     */
    protected function cotationCell(string $cotation, int $level): array
    {
        return [
            'pill'  => true,
            'text'  => $cotation,
            'fill'  => $this->levelBg[$level] ?? $this->levelBg[1],
            'color' => $this->levelText[$level] ?? $this->levelText[1]
        ];
    }

    /**
     * Cellule de niveau d'un risque, sous forme de pastille douce.
     *
     * @param  int       $level       Niveau de 1 a 4
     * @param  Translate $outputLangs Lang object
     * @return array                  Cellule de tableau
     */
    protected function levelCell(int $level, Translate $outputLangs): array
    {
        $level = isset($this->levelBg[$level]) ? $level : 1;

        return [
            'pill'  => true,
            'text'  => $outputLangs->transnoentities($this->levelLabelKey($level)),
            'fill'  => $this->tint($this->levelBg[$level], 0.66),
            'color' => $this->levelSoftText[$level]
        ];
    }

    /**
     * Chiffres du document unique, agreges en une passe.
     *
     * Tout ce que les deux documents affichent est calcule ici : les risques valides de l'entite
     * avec leur derniere cotation, leur repartition par niveau et par famille de danger, le
     * perimetre (GP/UT, evaluateurs), l'avancement du plan d'actions, la qualification RPS des
     * unites de travail et les accidents. Les modeles ne font plus que mettre en page.
     *
     * @param  array $moreParam More param (object/user/tmparray)
     * @return array            Chiffres du document unique
     * @throws Exception
     */
    protected function loadDigiriskStatistics(array $moreParam): array
    {
        require_once __DIR__ . '/../../../../class/digiriskelement.class.php';
        require_once __DIR__ . '/../../../../class/evaluator.class.php';
        require_once __DIR__ . '/../../../../class/riskanalysis/risk.class.php';

        $risk            = new Risk($this->db);
        $digiriskElement = new DigiriskElement($this->db);

        // Les deux documents portent sur tout le document unique de l'entite : aucun filtre
        // d'element, comme le gabarit ODT du DU
        $moreParam['filter'] = '';
        $riskInfos           = $risk->loadRiskInfos($moreParam);
        $elementInfos        = $digiriskElement->loadDigiriskElementInfos($moreParam);
        $evaluatorInfos      = Evaluator::loadEvaluatorInfos();

        $stats = [
            'risks'        => $riskInfos['current']['risks'] ?? [],
            'riskLevels'   => $riskInfos['current']['riskByRiskAssessmentLevels'] ?? [],
            'riskTasks'    => $riskInfos['current']['riskTasks'] ?? [],
            'totalRisks'   => (int) ($riskInfos['current']['totalRisks'] ?? 0),
            'elements'     => $elementInfos['current']['digiriskElements'] ?? [],
            'nbEvaluators' => (int) ($evaluatorInfos['nbEvaluators'] ?? 0),
            'levelCounts'  => [1 => 0, 2 => 0, 3 => 0, 4 => 0]
        ];

        // Les compteurs nbGroupment/nbWorkunit de loadDigiriskElementInfos() ne sont pas lus :
        // fetchDigiriskElementFlat() ne renseigne pas la propriete entity des elements, et ce
        // champ vide range tout le perimetre de l'entite courante dans le compteur 'shared'.
        // Les documents comptent donc eux-memes les elements qu'ils affichent
        $stats = array_merge($stats, $this->countElementTypes($stats['elements']));

        foreach (array_keys($stats['levelCounts']) as $level) {
            $stats['levelCounts'][$level] = count($stats['riskLevels'][$level] ?? []);
        }

        $stats['byCategory']  = $this->countRisksByCategory($stats['risks']);
        $stats['byElement']   = $this->groupRisksByElement($stats['risks']);
        $stats['actionPlan']  = $this->summarizeActionPlan($stats['riskTasks']);
        $stats['rps']         = $this->summarizePsychosocialScope($stats['elements']);
        $stats['rpsByElement'] = $riskInfos['current']['psychosocialRisksByGPUT'] ?? [];
        $stats['rpsByFactor']  = $riskInfos['current']['riskBySubCategories'] ?? [];
        $stats['accidents']   = $this->countAccidents();
        $stats['auditStart']  = $this->auditDate('DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_START_DATE');
        $stats['auditEnd']    = $this->auditDate('DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_AUDIT_END_DATE');

        return $stats;
    }

    /**
     * Nombre de groupements et d'unites de travail du perimetre.
     *
     * @param  array $elements Elements du perimetre
     * @return array           ['nbGroupment', 'nbWorkunit']
     */
    protected function countElementTypes(array $elements): array
    {
        $counts = ['nbGroupment' => 0, 'nbWorkunit' => 0];

        foreach ($elements as $element) {
            if (($element['object']->element_type ?? '') == 'groupment') {
                $counts['nbGroupment']++;
            } else {
                $counts['nbWorkunit']++;
            }
        }

        return $counts;
    }

    /**
     * Nombre de risques par famille de danger, de la plus representee a la moins representee.
     *
     * @param  array $risks Risques
     * @return array        Nombre de risques par position de famille
     */
    protected function countRisksByCategory(array $risks): array
    {
        $counts = [];

        foreach ($risks as $riskLine) {
            $category          = (int) ($riskLine->category ?? -1);
            $counts[$category] = ($counts[$category] ?? 0) + 1;
        }

        arsort($counts);

        return $counts;
    }

    /**
     * Risques regroupes par element porteur.
     *
     * loadRiskInfos() rend les risques deja tries par cotation decroissante : le regroupement
     * conserve cet ordre, il n'y a pas a retrier dans chaque groupe.
     *
     * @param  array $risks Risques
     * @return array        Risques par identifiant d'element
     */
    protected function groupRisksByElement(array $risks): array
    {
        $grouped = [];

        foreach ($risks as $riskLine) {
            $grouped[(int) $riskLine->fk_element][] = $riskLine;
        }

        return $grouped;
    }

    /**
     * Avancement du plan d'actions.
     *
     * Une action est soldee a 100 % d'avancement, en retard si son echeance est passee sans etre
     * soldee. Les prochaines echeances ne retiennent que les actions non soldees qui en portent
     * une, triees au plus proche : c'est ce que le lecteur a besoin de voir.
     *
     * @param  array $riskTasks Taches du plan d'actions, par identifiant de risque
     * @return array            ['total', 'done', 'ongoing', 'late', 'next' => taches]
     */
    protected function summarizeActionPlan(array $riskTasks): array
    {
        $summary = ['total' => 0, 'done' => 0, 'ongoing' => 0, 'late' => 0, 'next' => []];
        $now     = dol_now();

        foreach ($riskTasks as $tasks) {
            foreach ($tasks as $task) {
                $summary['total']++;

                if ((float) $task->progress >= 100) {
                    $summary['done']++;
                    continue;
                }

                $summary['ongoing']++;

                if (!empty($task->datee)) {
                    if ($task->datee < $now) {
                        $summary['late']++;
                    }
                    $summary['next'][] = $task;
                }
            }
        }

        usort($summary['next'], function ($first, $second) {
            return $first->datee <=> $second->datee;
        });

        return $summary;
    }

    /**
     * Qualification RPS des unites de travail.
     *
     * Comptee sur les lignes du bloc RPS (loadPsychosocialLines()), pour que le document donne les chiffres de
     * l'ecran (#5879) : une unite a qualifier qui porte deja un risque psychosocial y est concernee, et une unite
     * declaree non concernee n'y est jamais evaluee, meme avec d'anciens risques.
     *
     * @param  array $elements Elements du perimetre
     * @return array           ['units', 'concerned', 'notConcerned', 'toQualify', 'assessed',
     *                         'assessedConcerned' => unites concernees et evaluees]
     * @throws Exception
     */
    protected function summarizePsychosocialScope(array $elements): array
    {
        $summary = ['units' => 0, 'concerned' => 0, 'notConcerned' => 0, 'toQualify' => 0, 'assessed' => 0, 'assessedConcerned' => 0];

        $workUnitIds = [];
        foreach ($elements as $elementId => $element) {
            if (($element['object']->element_type ?? '') == 'workunit') {
                $workUnitIds[(int) $elementId] = true;
            }
        }

        $summary['units'] = count($workUnitIds);
        if (empty($workUnitIds)) {
            return $summary;
        }

        $lines = array_column($this->loadPsychosocialLines()['lines'], null, 'id');
        foreach (array_keys($workUnitIds) as $unitId) {
            $state = $lines[$unitId]['state'] ?? RpsScope::STATE_TO_QUALIFY;
            if ($state === RpsScope::STATE_CONCERNED) {
                $summary['concerned']++;
            } elseif ($state === RpsScope::STATE_NOT_CONCERNED) {
                $summary['notConcerned']++;
            } else {
                $summary['toQualify']++;
            }

            // Le bloc RPS ne cote que les unites concernees
            if (!empty($lines[$unitId]['done'])) {
                $summary['assessed']++;
                $summary['assessedConcerned']++;
            }
        }

        return $summary;
    }

    /**
     * Perimetre et evaluations RPS de l'entite, tels que les lit le bloc RPS (digiriskdolibarr_rps_scope_data.tpl.php) :
     * lus au premier appel, relus si le meme modele sert a une autre entite.
     *
     * @return array ['entity', 'elements' => GP/UT actifs par identifiant, 'lines' => unites de travail,
     *               'groupmentLines' => groupements, quand la configuration les fait evaluer (#6146),
     *               'assessments' => derniere evaluation consolidee par element (RpsAnswer::fetchLatestByElement()),
     *               'subCategories' => les 6 facteurs, par position]
     * @throws Exception
     */
    protected function loadPsychosocialLines(): array
    {
        // $db et $langs servent au gabarit
        global $conf, $db, $langs;

        if ($this->psychosocialLines !== null && $this->psychosocialLines['entity'] == $conf->entity) {
            return $this->psychosocialLines;
        }

        require_once __DIR__ . '/../../../../class/digiriskelement.class.php';
        require_once __DIR__ . '/../../../../class/riskanalysis/risk.class.php';

        $digiriskElement           = new DigiriskElement($this->db);
        $activeDigiriskElementList = $digiriskElement->getActiveDigiriskElements();
        if (!is_array($activeDigiriskElementList)) {
            $activeDigiriskElementList = [];
        }

        // Le gabarit remplit ces tableaux, sauf les evaluations : lues ici, il les reprend sans les relire
        $rpsLines               = [];
        $rpsGroupmentLines      = [];
        $rpsSubCategories       = [];
        $rpsAssessmentByElement = RpsAnswer::fetchLatestByElement($this->db);
        require __DIR__ . '/../../../tpl/riskanalysis/risk/digiriskdolibarr_rps_scope_data.tpl.php';

        $this->psychosocialLines = [
            'entity'         => $conf->entity,
            'elements'       => $activeDigiriskElementList,
            'lines'          => $rpsLines,
            'groupmentLines' => $rpsGroupmentLines,
            'assessments'    => $rpsAssessmentByElement,
            'subCategories'  => $rpsSubCategories,
        ];

        return $this->psychosocialLines;
    }

    /**
     * Ce que le document unique imprime du perimetre RPS - issue #5879 : la methode et la date d'evaluation des unites
     * concernees, le motif des unites non concernees, le niveau de chaque facteur, et le contexte de prevention.
     *
     * Les niveaux sont ceux du bloc RPS de chaque unite, et non ceux des risques charges par le document : une unite
     * declaree non concernee n'en a pas, meme si elle porte encore d'anciens risques.
     *
     * @param  array     $elements                Elements du document, dans l'ordre de l'arborescence (id => ['object', 'depth'])
     * @param  array     $psychosocialRisksByGPUT Cotations de Risk::loadRiskInfos(), par element, position et date : les
     *                                            groupements que la configuration ne fait pas evaluer, et le contexte
     *                                            releve avec l'ancienne methode
     * @param  Translate $outputLangs             Lang object
     * @return array                              concerned (label, groupment, method, date, value et level, 0 si pas encore evaluee),
     *                                            notConcerned (label, reason, date), assessments (par element : label,
     *                                            date, levels de 1 a 4 par facteur) et context (positions 6 et 7 : name,
     *                                            level, date et label de l'element de la derniere reponse)
     * @throws Exception
     */
    protected function loadPsychosocialScope(array $elements, array $psychosocialRisksByGPUT, Translate $outputLangs): array
    {
        $rps   = $this->loadPsychosocialLines();
        $lines = array_column(array_merge($rps['lines'], array_values($rps['groupmentLines'])), null, 'id');
        $scope = ['concerned' => [], 'notConcerned' => [], 'assessments' => [], 'context' => []];

        // Derniere reponse au contexte de prevention et a l'impact, qui decrivent l'entreprise et non une unite
        $answers       = [];
        $contextAnswer = function (int $position, int $level, string $date, string $label) use (&$answers) {
            if ($level > 0 && (!isset($answers[$position]) || $date > $answers[$position]['date'])) {
                $answers[$position] = ['level' => $level, 'date' => $date, 'label' => $label];
            }
        };

        foreach ($elements as $elementId => $element) {
            $label = $element['object']->ref . ' - ' . $element['object']->label;
            $line  = $lines[$elementId] ?? null;

            if ($line !== null && $line['state'] === RpsScope::STATE_NOT_CONCERNED) {
                $reason                  = trim(digiriskstandard_html_to_text((string) $line['reason']));
                $scope['notConcerned'][] = [
                    'label'  => $label,
                    'reason' => dol_strlen($reason) ? $reason : $outputLangs->transnoentities('PsychosocialReasonMissing'),
                    'date'   => (int) $line['scopeDate'],
                ];
                continue;
            }

            // Une unite concernee est citee meme sans evaluation, un groupement seulement s'il porte la sienne
            $coveredBy = (int) ($line['coveredBy']['id'] ?? 0);
            $ownDone   = $line !== null && $line['done'] && $coveredBy == 0;
            if ($line !== null && $line['state'] === RpsScope::STATE_CONCERNED && ($ownDone || $element['object']->element_type == 'workunit')) {
                $method = '';
                if ($line['done']) {
                    $assessment = $rps['assessments'][$coveredBy ?: $elementId] ?? null;
                    $method     = $this->psychosocialMethodLabel($assessment === null ? 'legacy' : RpsAnswer::getMethodOfCriteria(array_keys($assessment['criteria'])), $outputLangs);
                }
                if ($coveredBy > 0) {
                    $method = $outputLangs->transnoentities('DigiriskDuRpsMethodCovered', $method, $line['coveredBy']['ref']);
                }

                $scope['concerned'][] = [
                    'label'     => $label,
                    'groupment' => $element['object']->element_type != 'workunit',
                    'method'    => $method,
                    'date'      => ($line['done'] && !empty($line['date'])) ? $this->db->jdate($line['date']) : 0,
                    'value'     => $line['done'] ? (float) $line['average'] : 0.0,
                    'level'     => $line['done'] ? (int) $line['band'] : 0,
                ];
            }

            foreach ($rps['assessments'][$elementId]['context'] ?? [] as $position => $level) {
                $contextAnswer((int) $position, (int) $level, (string) $rps['assessments'][$elementId]['date'], $label);
            }

            // Risques de l'ancienne methode : le contexte partout, les facteurs des seuls elements absents du bloc RPS
            $levels     = [];
            $latestDate = '';
            foreach ($psychosocialRisksByGPUT[$elementId] ?? [] as $position => $cotations) {
                krsort($cotations);
                $date  = (string) array_key_first($cotations);
                $level = Risk::getPsychosocialScaleOfCotation((int) reset($cotations));
                if ($position > 5) {
                    $contextAnswer((int) $position, $level, $date, $label);
                } else {
                    $levels[(int) $position] = $level;
                    $latestDate              = max($latestDate, $date);
                }
            }
            if ($line !== null) {
                $levels     = $ownDone ? $line['levels'] : [];
                $latestDate = (string) $line['date'];
            }
            if (!empty($levels)) {
                $scope['assessments'][$elementId] = [
                    'label'  => $label,
                    'date'   => dol_strlen($latestDate) ? $this->db->jdate($latestDate) : 0,
                    'levels' => $levels,
                ];
            }
        }

        foreach (Risk::getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? [] as $subCategory) {
            $position = (int) $subCategory['position'];
            if (isset($answers[$position])) {
                $scope['context'][$position] = [
                    'name'  => $outputLangs->transnoentities($subCategory['label']),
                    'level' => $answers[$position]['level'],
                    'date'  => dol_strlen($answers[$position]['date']) ? $this->db->jdate($answers[$position]['date']) : 0,
                    'label' => $answers[$position]['label'],
                ];
            }
        }

        return $scope;
    }

    /**
     * Nom d'une methode d'evaluation des RPS.
     *
     * @param  string    $method      grid, point, consolidation (RpsAnswer::getMethodOfCriteria()) ou legacy, un risque
     *                                par facteur
     * @param  Translate $outputLangs Lang object
     * @return string                 Nom, vide si la methode n'est pas connue
     */
    protected function psychosocialMethodLabel(string $method, Translate $outputLangs): string
    {
        $keys = [
            'grid'          => 'PsychosocialQuestionnaireMethodGridShort',
            'point'         => 'PsychosocialQuestionnaireMethodPointShort',
            'consolidation' => 'DigiriskDuRpsMethodConsolidation',
            'legacy'        => 'DigiriskDuRpsMethodLegacy',
        ];

        return isset($keys[$method]) ? $outputLangs->transnoentities($keys[$method]) : '';
    }

    /**
     * Detail de l'evaluation RPS de chaque unite, imprime en derniere partie du document unique - issue #6167 : le
     * niveau et le commentaire de chaque question, regroupes par facteur, et les actions de prevention.
     *
     * Meme perimetre que le bloc RPS d'une unite (digiriskdolibarr_rps_scope_data.tpl.php) : sa derniere evaluation
     * consolidee, celle des groupements aussi quand la configuration les fait evaluer (#6146). Une unite couverte par
     * son groupement n'a pas de detail a elle : le groupement la cite. Une unite evaluee avec l'ancienne methode, un
     * risque par facteur, n'a pas de reponse par question a imprimer.
     *
     * @param  array     $elements    Elements du document, dans l'ordre de l'arborescence (id => ['object', 'depth'])
     * @param  Translate $outputLangs Lang object
     * @return array                  Par element, dans l'ordre de l'arborescence : label, type, date, method (grid,
     *                                point, consolidation ou vide), level (1 a 4), value (moyenne ou niveau le plus eleve), comment,
     *                                covers (unites qui reprennent son evaluation, par identifiant), factors (par position : name, key,
     *                                level, 0 pour le contexte, answers) et tasks
     * @throws Exception
     */
    protected function loadPsychosocialDetail(array $elements, Translate $outputLangs): array
    {
        if (empty($elements)) {
            return [];
        }

        // Perimetre et actions de chaque unite, tels que les lit le bloc RPS
        $rps = $this->loadPsychosocialLines();
        if (empty($rps['assessments'])) {
            return [];
        }

        return $this->buildPsychosocialDetail($elements, $rps['lines'], $rps['groupmentLines'], $rps['assessments'], $outputLangs);
    }

    /**
     * Branche d'un element dans l'arborescence a plat : l'element, puis tous ceux en dessous de lui.
     *
     * L'arborescence est a plat et en profondeur : les elements en dessous suivent le leur jusqu'au retour a son niveau.
     *
     * @param  int   $elementId Groupement ou unite de travail
     * @param  array $elements  Arborescence a plat (id => ['object', 'depth']), celle de fetchDigiriskElementFlat()
     * @return array            Elements de la branche, dans l'ordre de l'arborescence ; vide si l'element n'y est pas
     */
    protected function elementBranch(int $elementId, array $elements): array
    {
        $branch     = [];
        $startDepth = null;
        foreach ($elements as $id => $element) {
            if ($startDepth === null) {
                if ((int) $id !== $elementId) {
                    continue;
                }
                $startDepth = (int) $element['depth'];
            } elseif ((int) $element['depth'] <= $startDepth) {
                break;
            }

            $branch[$id] = $element;
        }

        return $branch;
    }

    /**
     * Detail RPS a imprimer pour un element : le sien et celui des elements en dessous, dans l'ordre de l'arborescence.
     * L'evaluation d'un groupement remplace celle des elements qu'elle couvre, et n'est imprimee qu'une fois.
     *
     * @param  int       $elementId   Groupement ou unite de travail
     * @param  Translate $outputLangs Lang object
     * @return array                  Unites de loadPsychosocialDetail(), par identifiant ; vide sans evaluation
     * @throws Exception
     */
    protected function loadElementPsychosocialDetail(int $elementId, Translate $outputLangs): array
    {
        require_once __DIR__ . '/../../../../class/digiriskelement.class.php';

        $digiriskElement = new DigiriskElement($this->db);
        $elements        = $digiriskElement->fetchDigiriskElementFlat(0, [], 'current');
        $detail          = $this->loadPsychosocialDetail($elements, $outputLangs);

        // Groupement qui porte l'evaluation de chaque element couvert
        $coveredBy = [];
        foreach ($detail as $carrierId => $unit) {
            foreach (array_keys($unit['covers']) as $coveredId) {
                $coveredBy[$coveredId] = $carrierId;
            }
        }

        $units = [];
        foreach (array_keys($this->elementBranch($elementId, $elements)) as $id) {
            $carrierId = isset($detail[$id]) ? (int) $id : (int) ($coveredBy[$id] ?? 0);
            if ($carrierId > 0) {
                $units[$carrierId] = $detail[$carrierId];
            }
        }

        return $units;
    }

    /**
     * Detail RPS de chaque unite, d'apres les lignes du bloc RPS : voir loadPsychosocialDetail().
     *
     * @param  array     $elements               Elements du document, dans l'ordre de l'arborescence
     * @param  array     $rpsLines               Lignes des unites de travail, de digiriskdolibarr_rps_scope_data.tpl.php
     * @param  array     $rpsGroupmentLines      Lignes des groupements evalues, du meme gabarit
     * @param  array     $rpsAssessmentByElement Derniere evaluation consolidee de chaque element, RpsAnswer::fetchLatestByElement()
     * @param  Translate $outputLangs            Lang object
     * @return array                             Voir loadPsychosocialDetail()
     */
    protected function buildPsychosocialDetail(array $elements, array $rpsLines, array $rpsGroupmentLines, array $rpsAssessmentByElement, Translate $outputLangs): array
    {
        require_once __DIR__ . '/../../../../lib/digiriskdolibarr_digiriskstandard.lib.php';

        $lines = [];
        foreach (array_merge($rpsLines, array_values($rpsGroupmentLines)) as $line) {
            $lines[(int) $line['id']] = $line;
        }

        // Les 8 sous-categories psychosociales : les facteurs 0 a 5, puis le contexte de prevention et l'impact
        $rpsSubCategoriesAll = [];
        foreach (Risk::getDangerSubCategories()[Risk::PSYCHOSOCIAL_CATEGORY_POSITION] ?? [] as $subCategory) {
            $rpsSubCategoriesAll[(int) $subCategory['position']] = $subCategory;
        }

        // Unites couvertes par un groupement : il les cite, c'est lui qui porte l'evaluation
        $covers        = [];
        $assessmentIds = [];
        foreach ($lines as $elementId => $line) {
            if (!empty($line['coveredBy']['id'])) {
                $covers[(int) $line['coveredBy']['id']][$elementId] = $line['ref'] . ' - ' . $line['label'];
            } elseif ($line['done'] && !empty($rpsAssessmentByElement[$elementId]['id'])) {
                $assessmentIds[$elementId] = (int) $rpsAssessmentByElement[$elementId]['id'];
            }
        }
        if (empty($assessmentIds)) {
            return [];
        }

        $assessments = RpsAnswer::fetchAnswersByAssessment($this->db, $assessmentIds);

        $detail = [];
        foreach (array_keys($elements) as $elementId) {
            $assessment = $assessments[$assessmentIds[$elementId] ?? 0] ?? [];
            if (empty($assessment['answers'])) {
                continue;
            }
            $line = $lines[$elementId];

            $factors  = [];
            $criteria = [];
            foreach ($assessment['answers'] as $answer) {
                $position = $answer['factor'];
                if (!isset($factors[$position])) {
                    $factors[$position] = [
                        'name'    => isset($rpsSubCategoriesAll[$position]) ? $outputLangs->transnoentities($rpsSubCategoriesAll[$position]['label']) : $outputLangs->transnoentities('PsychosocialRiskWithoutFactor'),
                        'key'     => ($position >= 0 && $position <= 5) ? 'F' . ($position + 1) : '',
                        // Le contexte de prevention et l'impact (6, 7) sont releves avec l'evaluation, hors cotation
                        'level'   => (int) ($line['levels'][$position] ?? 0),
                        'answers' => [],
                    ];
                }

                // Les criteres 1 a 26 sont numerotes comme dans la grille RPS-DU de l'INRS
                $factors[$position]['answers'][] = [
                    'label'   => (($answer['criterion'] >= 1 && $answer['criterion'] <= 26) ? $answer['criterion'] . '. ' : '') . trim($answer['label']),
                    'level'   => $answer['level'],
                    'comment' => digiriskstandard_html_to_text($answer['comment']),
                ];
                $criteria[] = $answer['criterion'];
            }
            ksort($factors);

            // Une action creee pour un facteur porte son nom en tete de libelle : le gabarit l'a deja lu
            $tasks = [];
            foreach ($line['tasks'] as $task) {
                $factor  = $task['factor'];
                $tasks[] = [
                    'position' => $factor ?? 99,
                    'factor'   => ($factor !== null && isset($rpsSubCategoriesAll[$factor])) ? 'F' . ($factor + 1) . ' - ' . $outputLangs->transnoentities($rpsSubCategoriesAll[$factor]['label']) : '',
                    'ref'      => $task['ref'],
                    'label'    => $task['text'],
                    'owner'    => $task['owner'],
                    'due'      => !empty($task['due']) ? $this->db->jdate($task['due']) : 0,
                    'progress' => $task['progress'],
                    'done'     => $task['done'],
                ];
            }
            usort($tasks, function ($first, $second) {
                return [$first['position'], $first['done'], $first['due'] ?: PHP_INT_MAX] <=> [$second['position'], $second['done'], $second['due'] ?: PHP_INT_MAX];
            });

            $detail[$elementId] = [
                'label'   => $line['ref'] . ' - ' . $line['label'],
                'type'    => $elements[$elementId]['object']->element_type ?? 'workunit',
                'date'    => !empty($line['date']) ? $this->db->jdate($line['date']) : 0,
                'method'  => RpsAnswer::getMethodOfCriteria($criteria),
                'level'   => (int) $line['band'],
                'value'   => (float) $line['average'],
                'comment' => digiriskstandard_html_to_text($assessment['comment']),
                'covers'  => $covers[$elementId] ?? [],
                'factors' => $factors,
                'tasks'   => $tasks,
            ];
        }

        return $detail;
    }

    /**
     * Libelle d'un niveau RPS, de Faible a Extreme, comme les pastilles du bloc RPS.
     *
     * @param  int       $level       Niveau de 1 a 4
     * @param  Translate $outputLangs Lang object
     * @return string                 Libelle
     */
    protected function psychosocialLevelLabel(int $level, Translate $outputLangs): string
    {
        $keys = [1 => 'Weak', 2 => 'Moderate', 3 => 'High', 4 => 'Extreme'];

        return $outputLangs->transnoentities($keys[$level] ?? $keys[1]);
    }

    /**
     * Ligne d'en-tete du detail RPS d'une unite : date et methode de l'evaluation, puis son niveau.
     *
     * @param  array     $unit        Unite de loadPsychosocialDetail()
     * @param  Translate $outputLangs Lang object
     * @return string                 "Evaluation du 09/12/2026 - Grille RPS-DU - Moyenne : 2,3 (Modere)"
     */
    protected function psychosocialDetailMeta(array $unit, Translate $outputLangs): string
    {
        $parts = [];
        if (!empty($unit['date'])) {
            $parts[] = $outputLangs->transnoentities('DigiriskDuRpsDetailAssessedOn', dol_print_date($unit['date'], 'day', 'tzuser', $outputLangs));
        }
        $method = $this->psychosocialMethodLabel($unit['method'], $outputLangs);
        if (dol_strlen($method)) {
            $parts[] = $method;
        }
        $parts[] = $outputLangs->transnoentities(Risk::getPsychosocialRatingLangKey('DigiriskDuClassicAverage')) . ' : '
            . price(round($unit['value'], 1), 0, $outputLangs, 0, 1, 1) . ' (' . $this->psychosocialLevelLabel($unit['level'], $outputLangs) . ')';

        return implode('  -  ', $parts);
    }

    /**
     * Detail RPS d'une unite : son titre, la date et la methode de l'evaluation, la cotation de chaque question
     * regroupee par facteur, puis les actions de prevention. Le document unique et le document RPS d'une unite
     * impriment le meme.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  array     $unit        Unite de loadPsychosocialDetail()
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @return void
     */
    protected function psychosocialDetailUnit($pdf, array $unit, Translate $outputLangs, float $size)
    {
        $this->sectionTitle($pdf, $unit['label'], $size, 70);
        $this->paragraph($pdf, $this->psychosocialDetailMeta($unit, $outputLangs), $size - 1, '', $this->inkMuted);
        if (!empty($unit['covers'])) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskDuRpsDetailCovers', implode(', ', $unit['covers'])), $size - 1);
        }
        if (dol_strlen($unit['comment'])) {
            $this->paragraph($pdf, $unit['comment'], $size - 1, 'I');
        }
        $pdf->Ln(1);

        $width = $this->contentWidth($pdf);
        $rows  = [];
        foreach ($unit['factors'] as $factor) {
            $rows[] = [
                ['text' => (dol_strlen($factor['key']) ? $factor['key'] . ' - ' : '') . $factor['name'], 'bold' => true],
                $factor['level'] > 0 ? $this->psychosocialPill($factor['level'], $outputLangs) : ['text' => '-', 'align' => 'C', 'color' => $this->inkMuted],
                $factor['level'] > 0 ? '' : ['text' => $outputLangs->transnoentities('PsychosocialContextFactorHint'), 'color' => $this->inkMuted],
                '_next' => !empty($factor['answers'])
            ];
            foreach ($factor['answers'] as $answer) {
                $rows[] = [
                    $answer['label'],
                    $this->psychosocialPill($answer['level'], $outputLangs),
                    dol_strlen($answer['comment']) ? $answer['comment'] : ['text' => '-', 'color' => $this->inkMuted]
                ];
            }
        }
        $this->table($pdf, [
            $outputLangs->transnoentities('DigiriskDuRpsDetailQuestion'),
            ['text' => $outputLangs->transnoentities('DigiriskDuRpsDetailLevel'), 'align' => 'C'],
            $outputLangs->transnoentities('DigiriskDuRpsDetailComment')
        ], $rows, [$width * 0.50, $width * 0.14, $width * 0.36], $size - 1);

        $this->psychosocialDetailTasks($pdf, $unit['tasks'], $outputLangs, $size);
    }

    /**
     * Actions de prevention d'une unite du detail RPS : le facteur vise, l'action, son responsable, son echeance et
     * son avancement, selon les reglages des documents.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  array     $tasks       Actions de loadPsychosocialDetail()
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @return void
     */
    protected function psychosocialDetailTasks($pdf, array $tasks, Translate $outputLangs, float $size)
    {
        $showDone        = getDolGlobalInt($this->showTaskDoneConst);
        $showRef         = !getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_REF_IN_DOCUMENT');
        $showResponsible = !$this->hideTaskResponsible && !getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_RESPONSIBLE_IN_DOCUMENT');
        $showDate        = !getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_DATE_IN_DOCUMENT');

        $rows       = [];
        $hiddenDone = 0;
        foreach ($tasks as $task) {
            if ($task['done'] && !$showDone) {
                $hiddenDone++;
                continue;
            }

            $row = [
                dol_strlen($task['factor']) ? $task['factor'] : ['text' => $outputLangs->transnoentities('DigiriskDuRpsDetailAllFactors'), 'color' => $this->inkMuted],
                $task['label'] . ($showRef && dol_strlen($task['ref']) ? "\n" . $task['ref'] : '')
            ];
            if ($showResponsible) {
                $row[] = dol_strlen($task['owner']) ? $task['owner'] : ['text' => '-', 'color' => $this->inkMuted];
            }
            if ($showDate) {
                // Echeance posee par dol_mktime() dans le fuseau de saisie : relue dans ce fuseau, comme taskDetails()
                $row[] = ['text' => !empty($task['due']) ? dol_print_date($task['due'], 'day', 'auto', $outputLangs) : '-', 'align' => 'C'];
            }
            $row[]  = ['text' => $task['done'] ? $outputLangs->transnoentities('DigiriskDuClassicTaskDone') : $task['progress'] . ' %', 'align' => 'C'];
            $rows[] = $row;
        }

        $width  = $this->contentWidth($pdf);
        $header = [$outputLangs->transnoentities('DigiriskDuFactor'), $outputLangs->transnoentities('DigiriskDuRpsDetailAction')];
        $widths = [$width * 0.24, $width * 0.34];
        if ($showResponsible) {
            $header[] = $outputLangs->transnoentities('Responsible');
            $widths[] = $width * 0.16;
        }
        if ($showDate) {
            $header[] = ['text' => $outputLangs->transnoentities('Deadline'), 'align' => 'C'];
            $widths[] = $width * 0.13;
        }
        $header[] = ['text' => $outputLangs->transnoentities('DigiriskProgress'), 'align' => 'C'];
        $widths[] = $width * 0.13;

        // Les colonnes masquees laissent leur place a l'action
        $widths[1] += $width - array_sum($widths);

        // Le titre ne termine jamais une page : il garde sous lui l'entete du tableau et sa premiere ligne, dans la
        // limite d'une ligne raisonnable
        $firstRow = empty($rows) ? $this->height : min($this->tableRowHeight($pdf, $rows[0], $widths, $size - 2), 40) + $this->tableHeaderHeight($pdf, $header, $widths, $size - 1);
        $this->checkPageBreak($pdf, $this->height + 1.5 + $firstRow);
        $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskDuRpsDetailActions'), $size, 'B', $this->ink);

        if (empty($rows)) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskDuClassicNoAction'), $size - 1, 'I', $this->inkMuted);
        } else {
            $this->table($pdf, $header, $rows, $widths, $size - 1);
        }

        if ($hiddenDone > 0) {
            $this->paragraph($pdf, $outputLangs->transnoentities('DigiriskDuClassicDoneHidden', (string) $hiddenDone), $size - 1, 'I', $this->inkMuted);
        }
    }

    /**
     * Pastille d'un niveau RPS, aux couleurs du tableau des RPS par unite.
     *
     * @param  int       $level       Niveau de 1 a 4
     * @param  Translate $outputLangs Lang object
     * @return array                  Cellule de tableau
     */
    protected function psychosocialPill(int $level, Translate $outputLangs): array
    {
        $level = isset($this->levelBg[$level]) ? $level : 1;

        return ['pill' => true, 'text' => $this->psychosocialLevelLabel($level, $outputLangs), 'fill' => $this->levelBg[$level], 'color' => $this->levelText[$level]];
    }

    /**
     * Accidents du travail de l'entite : le total et les douze derniers mois.
     *
     * @return array ['total', 'lastYear']
     * @throws Exception
     */
    protected function countAccidents(): array
    {
        require_once __DIR__ . '/../../../../class/accident.class.php';

        $accident = new Accident($this->db);

        $counts    = ['total' => 0, 'lastYear' => 0];
        $accidents = $accident->fetchAll('DESC', 't.accident_date', 0, 0, ['customsql' => 't.status >= ' . Accident::STATUS_VALIDATED]);
        if (!is_array($accidents)) {
            return $counts;
        }

        $oneYearAgo = dol_time_plus_duree(dol_now(), -1, 'y');
        foreach ($accidents as $accidentLine) {
            $counts['total']++;
            if (!empty($accidentLine->accident_date) && $accidentLine->accident_date >= $oneYearAgo) {
                $counts['lastYear']++;
            }
        }

        return $counts;
    }

    /**
     * Date d'audit du document unique, saisie sur la fiche du DU.
     *
     * Elle est stockee au format Y-m-d dans une constante : dol_stringtotime() la rend en
     * timestamp, 0 si elle n'a pas ete saisie.
     *
     * @param  string $constName Nom de la constante
     * @return int               Timestamp, 0 si absente
     */
    protected function auditDate(string $constName): int
    {
        $value = getDolGlobalString($constName);

        return dol_strlen($value) ? (int) dol_stringtotime($value, 1) : 0;
    }

    /**
     * Libelle d'un element du perimetre, prefixe par sa profondeur dans l'arborescence.
     *
     * @param  array $element Element ['object' => DigiriskElement, 'depth' => int]
     * @param  bool  $indent  Prefixer le libelle par sa profondeur
     * @return string         Libelle a afficher
     */
    protected function elementLabel(array $element, bool $indent = true): string
    {
        $label = $element['object']->ref . ' - ' . $element['object']->label;

        return $indent ? str_repeat('  ', (int) ($element['depth'] ?? 0)) . $label : $label;
    }

    /**
     * Libelle de la periode d'evaluation, pour l'en-tete des deux documents.
     *
     * @param  array     $stats       Chiffres du document unique
     * @param  Translate $outputLangs Lang object
     * @return string                 Periode, vide si aucune date n'est saisie
     */
    protected function auditPeriodLabel(array $stats, Translate $outputLangs): string
    {
        if (empty($stats['auditStart']) && empty($stats['auditEnd'])) {
            return '';
        }

        if (!empty($stats['auditStart']) && !empty($stats['auditEnd'])) {
            $start = dol_print_date($stats['auditStart'], 'day', 'tzuser', $outputLangs);
            $end   = dol_print_date($stats['auditEnd'], 'day', 'tzuser', $outputLangs);

            // Une evaluation tenue sur une seule journee ne repete pas deux fois la meme date
            if ($start == $end) {
                return $outputLangs->transnoentities('DigiriskSynthesisPeriodOn', $start);
            }

            return $outputLangs->transnoentities('DigiriskSynthesisPeriodFromTo', $start, $end);
        }

        return $outputLangs->transnoentities('DigiriskSynthesisPeriodSince', dol_print_date($stats['auditStart'] ?: $stats['auditEnd'], 'day', 'tzuser', $outputLangs));
    }

    /**
     * Libelle d'une famille de danger.
     *
     * @param  Risk   $risk     Instance servant a lire le referentiel
     * @param  int    $position Position de la famille
     * @return string           Nom de la famille, vide si elle n'existe plus au referentiel
     */
    protected function categoryLabel(Risk $risk, int $position): string
    {
        $name = $risk->getDangerCategoryNameByPosition($position);

        return ($name === -1 || $name === null) ? '' : (string) $name;
    }

    /**
     * Description d'un risque, debarrassee de son HTML et ramenee a une longueur lisible.
     *
     * @param  object $riskLine  Risque
     * @param  int    $maxLength Longueur maximale
     * @return string            Description
     */
    protected function riskDescription($riskLine, int $maxLength = 160): string
    {
        $description = saturne_flatten_wysiwyg_blocks($riskLine->description ?? '', true);

        return dol_strlen($description) > $maxLength ? dol_trunc($description, $maxLength) : $description;
    }

    /**
     * Mesures de prevention en place pour un risque : les libelles de ses actions.
     *
     * C'est la lecture terrain du plan d'actions - ce qui est fait ou engage pour ce risque -
     * la ou summarizeActionPlan() en donne la vue d'ensemble chiffree.
     *
     * @param  int       $riskId      Identifiant du risque
     * @param  array     $riskTasks   Taches du plan d'actions, par identifiant de risque
     * @param  Translate $outputLangs Lang object
     * @param  int       $maxActions  Nombre maximal d'actions citees
     * @return string                 Mesures, vide si le risque n'en porte aucune
     */
    protected function riskMeasures(int $riskId, array $riskTasks, Translate $outputLangs, int $maxActions = 3): string
    {
        if (empty($riskTasks[$riskId])) {
            return '';
        }

        $lines = [];
        foreach ($riskTasks[$riskId] as $task) {
            if (count($lines) >= $maxActions) {
                $lines[] = '...';
                break;
            }

            $state   = ((float) $task->progress >= 100) ? $outputLangs->transnoentities('ListingRisksActionsDone') : ((int) $task->progress) . ' %';
            $lines[] = $task->label . ' (' . $state . ')';
        }

        return implode("\n", $lines);
    }

    /**
     * Whether a block of a height still fits on the current page. A block higher than a page never fits anywhere: it
     * is said to fit, it will flow over the next page wherever it starts
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  float $height Height of the block
     * @return bool          True when the block fits under the current position
     */
    protected function fitsOnPage($pdf, float $height): bool
    {
        if ($height >= $pdf->getPageHeight() - $this->marge_haute - $pdf->getBreakMargin()) {
            return true;
        }

        return $pdf->GetY() + $height + $pdf->getBreakMargin() <= $pdf->getPageHeight();
    }

    /**
     * State of an action: done, late, in progress or to do
     *
     * @param  stdClass  $action      Action, from digiriskdolibarr_get_actions_by_type()
     * @param  Translate $outputLangs Lang object for output
     * @return array{label: string, color: array, progress: int} Label and color of the state, progress of the action
     */
    protected function actionState($action, Translate $outputLangs): array
    {
        $progress = max(0, min(100, (int) $action->progress));
        $deadline = (!empty($action->datee) && $action->datee !== '0000-00-00 00:00:00') ? $this->db->jdate($action->datee) : 0;

        if ($progress >= 100) {
            return ['label' => $outputLangs->transnoentities('QQOQCPPdfStateDone'), 'color' => $this->doneColor, 'progress' => 100];
        }
        if (!empty($deadline) && $deadline < dol_now()) {
            return ['label' => $outputLangs->transnoentities('QQOQCPPdfStateLate'), 'color' => $this->accentWarn, 'progress' => $progress];
        }
        if ($progress > 0) {
            return ['label' => $outputLangs->transnoentities('QQOQCPPdfStateInProgress'), 'color' => $this->accent, 'progress' => $progress];
        }

        return ['label' => $outputLangs->transnoentities('QQOQCPPdfStateTodo'), 'color' => $this->inkMuted, 'progress' => 0];
    }

    /**
     * Pills of the tags of an action, each tinted with the color of its category
     *
     * @param  TCPDF $pdf   PDF handler
     * @param  array $tags  Tags, from digiriskdolibarr_get_actions_tags()
     * @param  float $x     Left of the area
     * @param  float $y     Top of the area
     * @param  float $width Width of the area
     * @param  float $size  Font size
     * @param  bool  $draw  Draw the pills, false only measures them
     * @return float        Height of the pills
     */
    protected function tagChips($pdf, array $tags, float $x, float $y, float $width, float $size, bool $draw): float
    {
        $height   = 5;
        $gap      = 1.6;
        $fontSize = $size - 2.5;
        $cursorX  = $x;
        $cursorY  = $y;

        foreach ($tags as $tag) {
            $label = (string) $tag['label'];
            $pdf->SetFont('', 'B', $fontSize);
            $chipWidth = min($width, $pdf->GetStringWidth($label) + 6);
            if ($cursorX > $x && $cursorX + $chipWidth > $x + $width) {
                $cursorX  = $x;
                $cursorY += $height + $gap;
            }

            if ($draw) {
                $color = $this->hexColor((string) $tag['color']) ?: $this->inkMuted;
                $this->pill($pdf, $cursorX, $cursorY, $chipWidth, $height, $label, $this->tint($color, 0.8), $this->shade($color, 0.45), $fontSize);
            }
            $cursorX += $chipWidth + $gap;
        }

        return $cursorY + $height - $y;
    }

    /**
     * Darken a color towards the black
     *
     * @param  array $color Color
     * @param  float $ratio Share of black, from 0 to 1
     * @return array        Darkened color
     */
    protected function shade(array $color, float $ratio): array
    {
        return [
            (int) round($color[0] * (1 - $ratio)),
            (int) round($color[1] * (1 - $ratio)),
            (int) round($color[2] * (1 - $ratio))
        ];
    }

    /**
     * Color of a category, stored as a hexadecimal code
     *
     * @param  string $hex Code, with or without its #
     * @return array       Color, empty when the code is not a color
     */
    protected function hexColor(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) {
            return [];
        }

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /**
     * Cut a text to a number of lines, an ellipsis ending it
     *
     * @param  TCPDF  $pdf      PDF handler, its font set
     * @param  string $text     Text
     * @param  float  $width    Width of a line
     * @param  int    $maxLines Lines to keep
     * @return string           Text, cut when it is longer
     */
    protected function fitLines($pdf, string $text, float $width, int $maxLines): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '' || $pdf->getNumLines($text, $width) <= $maxLines) {
            return $text;
        }

        $words = explode(' ', $text);
        while (count($words) > 1) {
            array_pop($words);
            $candidate = implode(' ', $words) . '...';
            if ($pdf->getNumLines($candidate, $width) <= $maxLines) {
                return $candidate;
            }
        }

        return $text;
    }

    /*
     * Fortes chaleurs
     */

    /**
     * Mesures de l'entreprise contre les episodes de chaleur intense (#4465) : celles de chaque niveau de vigilance, les
     * consignes communes aux trois, puis les unites dont le risque d'ambiance thermique est evalue.
     *
     * Les mesures sont celles que l'entreprise a enregistrees (admin/config/heatwave.php). Un texte qu'elle n'a pas ecrit
     * est imprime « a completer » : le document n'affirme jamais une mesure que personne n'a validee.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  array     $elements    Elements du perimetre (id => ['object' => DigiriskElement, 'depth' => int])
     * @param  array     $riskLevels  Risques par niveau de cotation
     * @return void
     * @throws Exception
     */
    protected function heatWaveContent($pdf, Translate $outputLangs, float $size, array $elements, array $riskLevels)
    {
        require_once __DIR__ . '/../../../../lib/digiriskdolibarr_heatwave.lib.php';

        $fields     = digiriskdolibarr_heatwave_fields();
        $dateUpdate = getDolGlobalInt(DIGIRISK_HEATWAVE_DATE_CONST);
        $width      = $this->contentWidth($pdf);
        $gridSize   = $size - 2;

        $this->text($pdf, $outputLangs->transnoentities('DigiriskDuHeatWaveIntro'), $size - 1);
        if ($dateUpdate > 0) {
            $this->text($pdf, $outputLangs->transnoentities('DigiriskDuHeatWaveSavedOn', dol_print_date($dateUpdate, 'day', 'tzuser', $outputLangs)), $size - 1, 'I', $this->inkMuted);
        }

        $rows = [];
        foreach ($fields['levels'] as $level) {
            $rows[] = [
                ['chip' => true, 'text' => $outputLangs->transnoentities($level['label']), 'style' => 'B', 'chipFill' => $level['color'], 'color' => $level['ink']],
                $outputLangs->transnoentities($level['meaning']),
                $this->heatWaveCell($level['const'], $dateUpdate, $outputLangs)
            ];
        }
        $this->gridTable($pdf, [
            ['width' => $width * 0.14, 'header' => $outputLangs->transnoentities('DigiriskDuHeatWaveLevel'), 'align' => 'C'],
            ['width' => $width * 0.26, 'header' => $outputLangs->transnoentities('DigiriskDuHeatWaveMeaning')],
            ['width' => $width * 0.60, 'header' => $outputLangs->transnoentities('DigiriskDuHeatWaveMeasures')]
        ], $rows, $gridSize, ['valign' => 'T']);

        $rows = [];
        foreach ($fields['topics'] as $name => $topic) {
            $cell = $this->heatWaveCell($topic['const'], $dateUpdate, $outputLangs);
            if ($name == 'rescue') {
                $cell['blocks'] = array_merge($cell['blocks'], $this->heatWaveContactBlocks($outputLangs));
            }
            $rows[] = [
                ['blocks' => [['text' => $outputLangs->transnoentities($topic['label']), 'style' => 'B'], ['text' => $outputLangs->transnoentities('HeatWaveArticle', $topic['article']), 'color' => $this->inkMuted]]],
                $cell
            ];
        }
        $this->gridTable($pdf, [
            ['width' => $width * 0.30, 'header' => $outputLangs->transnoentities('DigiriskDuHeatWaveTopic')],
            ['width' => $width * 0.70, 'header' => $outputLangs->transnoentities('DigiriskDuHeatWaveInstructions')]
        ], $rows, $gridSize, ['valign' => 'T']);

        $this->heatWaveUnits($pdf, $outputLangs, $size, $elements, $riskLevels);
    }

    /**
     * Mesures enregistrees, une puce par mesure, ou la mention « a completer ».
     *
     * @param  string    $const       Constante du texte
     * @param  int       $dateUpdate  Dernier enregistrement des mesures, 0 si l'entreprise ne les a jamais enregistrees
     * @param  Translate $outputLangs Lang object
     * @return array                  Cellule de gridTable()
     */
    protected function heatWaveCell(string $const, int $dateUpdate, Translate $outputLangs): array
    {
        $lines = $dateUpdate > 0 ? digiriskdolibarr_heatwave_lines($this->plainText(getDolGlobalString($const))) : [];
        if (empty($lines)) {
            return ['blocks' => [['text' => $outputLangs->transnoentities('DigiriskDuHeatWaveToComplete'), 'style' => 'B', 'color' => $this->accentWarn]]];
        }

        return ['blocks' => array_map(static function (string $line): array {
            return ['text' => '- ' . $line];
        }, $lines)];
    }

    /**
     * Numeros d'urgence de l'entreprise, sous les consignes de secours.
     *
     * @param  Translate $outputLangs Lang object
     * @return array                  Blocs de la cellule, aucun si aucun numero n'est saisi
     */
    protected function heatWaveContactBlocks(Translate $outputLangs): array
    {
        $contacts = array_map(static function (array $contact) use ($outputLangs): string {
            return $outputLangs->transnoentities($contact['label']) . ' : ' . $contact['phone'];
        }, digiriskdolibarr_heatwave_contacts($this->db));

        return empty($contacts) ? [] : [['gap' => 1.2], ['text' => implode('   |   ', $contacts), 'style' => 'B']];
    }

    /**
     * Unites dont le risque d'ambiance thermique est evalue, les plus exposees en tete.
     *
     * @param  TCPDF     $pdf         PDF handler
     * @param  Translate $outputLangs Lang object
     * @param  float     $size        Taille de police
     * @param  array     $elements    Elements du perimetre
     * @param  array     $riskLevels  Risques par niveau de cotation
     * @return void
     * @throws Exception
     */
    protected function heatWaveUnits($pdf, Translate $outputLangs, float $size, array $elements, array $riskLevels)
    {
        $risk = new Risk($this->db);
        $rows = [];
        foreach ([4, 3, 2, 1] as $level) {
            foreach ($riskLevels[$level] ?? [] as $riskLine) {
                $element = $elements[$riskLine->fk_element] ?? null;
                if ((int) $riskLine->category != Risk::THERMAL_CATEGORY_POSITION || empty($element)) {
                    continue;
                }

                $rows[] = [
                    ['text' => $this->elementLabel($element, false), 'style' => 'B'],
                    $riskLine->ref,
                    $this->cotationChip($risk->getCotationLabel($riskLine->riskAssessmentCotation, $riskLine->riskAssessmentMethod), $level),
                    $this->plainText((string) $riskLine->description)
                ];
            }
        }

        $title = $outputLangs->transnoentities('DigiriskDuHeatWaveUnits');
        if (empty($rows)) {
            $this->ensureSpace($pdf, 20);
            $this->text($pdf, $title, $size, 'B', $this->ink);
            $this->text($pdf, $outputLangs->transnoentities('DigiriskDuHeatWaveNoUnit'), $size - 1, 'I', $this->inkMuted);
            return;
        }

        $width = $this->contentWidth($pdf);
        $this->gridTable($pdf, [
            ['width' => $width * 0.32, 'header' => $outputLangs->transnoentities('DigiriskDuUnit')],
            ['width' => $width * 0.14, 'header' => $outputLangs->transnoentities('DigiriskDuClassicRiskRef')],
            ['width' => $width * 0.10, 'header' => $outputLangs->transnoentities('DigiriskDuClassicCotationShort'), 'align' => 'C'],
            ['width' => $width * 0.44, 'header' => $outputLangs->transnoentities('DigiriskDuClassicRiskDescription')]
        ], $rows, $size - 2, ['valign' => 'T', 'title' => $title, 'titleSize' => $size]);
    }

    /*
     * Tableau
     */

    /**
     * Bas de la zone de contenu de la page courante.
     *
     * @param  TCPDF $pdf PDF handler
     * @return float      Ordonnee
     */
    protected function pageBottom($pdf): float
    {
        return $pdf->getPageHeight() - self::FOOTER_BAND;
    }

    /**
     * Ouvre une nouvelle page si la hauteur demandee ne tient pas sous la position courante.
     *
     * @param  TCPDF $pdf    PDF handler
     * @param  float $height Hauteur necessaire
     * @return void
     */
    protected function ensureSpace($pdf, float $height)
    {
        if ($pdf->GetY() + $height > $this->pageBottom($pdf)) {
            $this->newPage($pdf);
        }
    }

    /**
     * Hauteur d'une ligne de texte pour un corps donne.
     *
     * @param  float $size Taille de police
     * @return float       Hauteur en mm
     */
    protected function lineHeight(float $size): float
    {
        return $size * 0.3528 * self::LINE_SPACING;
    }

    /**
     * Tableau a la charte des documents du DU : entete en capitales sur un filet d'encre, lignes
     * separees par un filet fin, une sur deux sur un fond tres clair, pas de bordure verticale.
     *
     * Les cellules sont mises en lignes ici plutot que par MultiCell : une ligne de tableau plus
     * haute que la place restante est alors coupee entre deux lignes de texte et continue sur la
     * page suivante, sous l'entete repete. Une ligne qui tient sur une page n'est jamais coupee.
     *
     * Une colonne : ['width' => mm, 'header' => texte ou cellule (+ 'upper', 'bar' => couleur),
     * 'align' => L|C|R]. Une cellule : un texte, ou ['text' | 'blocks' => [['text', 'style',
     * 'color']], 'style', 'align', 'color', 'size', 'indent', 'image' => chemin, 'chip' => true,
     * 'chipFill']. Une ligne marquee '_total' est une ligne de totaux, une ligne marquee '_next' un
     * intertitre, qui ne termine jamais une page : il passe a la suivante avec la ligne qu'il annonce.
     *
     * @param  TCPDF $pdf     PDF handler
     * @param  array $columns Colonnes
     * @param  array $rows    Lignes, chacune une liste de cellules
     * @param  float $size    Taille de police
     * @param  array $options header (bool, vrai par defaut), valign (T|M), imageSize (mm), zebra (bool), title (pose
     *                        au-dessus du tableau, sur la meme page que sa premiere ligne), titleSize
     * @return void
     */
    protected function gridTable($pdf, array $columns, array $rows, float $size, array $options = [])
    {
        $table = [
            'header'    => $options['header'] ?? true,
            'valign'    => $options['valign'] ?? 'M',
            'imageSize' => $options['imageSize'] ?? 8,
            'zebra'     => $options['zebra'] ?? true,
            'size'      => $size,
            'lineH'     => $this->lineHeight($size),
            'width'     => array_sum(array_column($columns, 'width'))
        ];

        $pdf->SetAutoPageBreak(false);

        if ($table['header']) {
            $headerCells = [];
            foreach ($columns as $index => $column) {
                $headerCell = is_array($column['header'] ?? '') ? $column['header'] : ['text' => (string) ($column['header'] ?? '')];
                if ($headerCell['upper'] ?? true) {
                    $headerCell['text'] = dol_strtoupper((string) ($headerCell['text'] ?? ''));
                }
                $headerCell = array_merge(['style' => 'B', 'color' => $this->inkMuted, 'size' => max(5, $size - 1.6), 'align' => $column['align'] ?? 'L', 'valign' => 'M', 'fitWords' => true], $headerCell);

                $headerCells[$index]        = $this->layoutCell($pdf, $headerCell, $column, $table);
                $headerCells[$index]['headerBar'] = $headerCell['bar'] ?? [];
            }
            $table['headerCells']  = $headerCells;
            $table['headerHeight'] = $this->rowHeight($headerCells, $table) + 1.5;
        }

        $layouts = [];
        foreach ($rows as $row) {
            $layout = [];
            foreach ($columns as $index => $column) {
                $layout[$index] = $this->layoutCell($pdf, $row[$index] ?? '', $column, $table);
            }
            $layouts[] = ['cells' => $layout, 'total' => !empty($row['_total']), 'next' => !empty($row['_next'])];
        }

        // L'entete ne termine jamais une page : il garde au moins le debut de la premiere ligne
        // et son titre, quand il en a un, ne reste pas seul au-dessus
        $title       = (string) ($options['title'] ?? '');
        $titleSize   = (float) ($options['titleSize'] ?? $size);
        $titleHeight = dol_strlen($title) ? $this->lineHeight($titleSize) + 2 : 0;
        $firstRow    = !empty($layouts) ? min($this->rowHeight($layouts[0]['cells'], $table), 30) : 0;
        if (!empty($layouts[0]['next']) && isset($layouts[1])) {
            $firstRow += min($this->rowHeight($layouts[1]['cells'], $table), 30);
        }
        if ($pdf->GetY() + $titleHeight + ($table['headerHeight'] ?? 0) + $firstRow > $this->pageBottom($pdf)) {
            $this->newPage($pdf);
        }
        $this->text($pdf, $title, $titleSize, 'B', $this->ink);
        if ($table['header']) {
            $this->drawGridHeader($pdf, $columns, $table);
        }

        foreach ($layouts as $index => $layout) {
            if ($index > 0 && $layout['next'] && isset($layouts[$index + 1])) {
                $keptHeight = $this->rowHeight($layout['cells'], $table) + $this->rowHeight($layouts[$index + 1]['cells'], $table);
                $fullPage   = $this->pageBottom($pdf) - $this->marge_haute - ($table['headerHeight'] ?? 0);
                if ($keptHeight <= $fullPage && $pdf->GetY() + $keptHeight > $this->pageBottom($pdf)) {
                    $this->newPage($pdf);
                    if ($table['header']) {
                        $this->drawGridHeader($pdf, $columns, $table);
                    }
                }
            }

            $rowStyle = ['zebra' => $table['zebra'] && ($index % 2) === 1 && !$layout['total'], 'total' => $layout['total']];
            $this->drawGridRow($pdf, $columns, $layout['cells'], $table, $rowStyle);
        }

        $pdf->SetAutoPageBreak(true, self::FOOTER_BAND);
        $pdf->SetY($pdf->GetY() + 4);
        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Met une cellule en lignes a la largeur de sa colonne.
     *
     * Chaque ligne porte sa hauteur, sa taille de police et ses ornements : un bloc peut avoir
     * sa propre taille ('size'), un trait de couleur sur toute sa hauteur ('bar'), une pastille
     * devant sa premiere ligne ('badge' => ['text', 'fill', 'ink']), ou n'etre qu'un espace
     * ('gap' => mm).
     *
     * @param  TCPDF        $pdf    PDF handler
     * @param  string|array $cell   Cellule
     * @param  array        $column Colonne
     * @param  array        $table  Reglages du tableau
     * @return array                Cellule mise en lignes
     */
    protected function layoutCell($pdf, $cell, array $column, array $table): array
    {
        if (!is_array($cell)) {
            $cell = ['text' => (string) $cell];
        }

        $size   = (float) ($cell['size'] ?? $table['size']);
        $indent = (float) ($cell['indent'] ?? 0);
        $inner  = max(2, $column['width'] - (2 * self::GRID_PAD_X) - $indent);
        $isChip = !empty($cell['chip']);
        $blocks = $cell['blocks'] ?? [['text' => (string) ($cell['text'] ?? ''), 'style' => $cell['style'] ?? '', 'color' => $cell['color'] ?? null]];

        // Un entete se replie entre ses mots, jamais au milieu d'un mot : sa police retrecit
        // jusqu'a ce que son mot le plus long tienne dans la colonne
        if (!empty($cell['fitWords'])) {
            foreach ($blocks as $block) {
                $pdf->SetFont('', (string) ($block['style'] ?? ''), $size);
                foreach (preg_split('/\s+/', (string) ($block['text'] ?? '')) as $word) {
                    while ($size > 4.5 && $pdf->GetStringWidth($word) > $inner) {
                        $size -= 0.25;
                        $pdf->SetFont('', (string) ($block['style'] ?? ''), $size);
                    }
                }
            }
        }

        // Une cellule sans couleur imposee ecrit en encre de texte courant, en encre de titre
        // quand elle est en gras
        $cellColor = $cell['color'] ?? (strpos((string) ($cell['style'] ?? ''), 'B') !== false ? $this->ink : $this->inkSoft);

        $lines = [];
        foreach ($blocks as $block) {
            if (isset($block['gap'])) {
                $lines[] = ['text' => '', 'gap' => true, 'h' => (float) $block['gap']];
                continue;
            }

            $style     = (string) ($block['style'] ?? '');
            $blockSize = (float) ($block['size'] ?? $size);
            $color     = $block['color'] ?? (isset($cell['blocks']) ? (strpos($style, 'B') !== false ? $this->ink : $this->inkSoft) : $cellColor);
            $bar       = $block['bar'] ?? [];
            $badge     = $block['badge'] ?? [];
            $height    = $this->lineHeight($blockSize) + ($isChip ? 1.8 : 0);

            // Le trait decale le texte ; la pastille prend la place du debut de la premiere ligne
            $barOffset   = !empty($bar) ? 2.6 : 0;
            $badgeWidth  = 0;
            if (!empty($badge)) {
                $pdf->SetFont('', 'B', 5.6);
                $badgeWidth = $pdf->GetStringWidth($badge['text']) + 3.2;
            }
            $width      = $inner - $barOffset;
            $firstWidth = $width - ($badgeWidth > 0 ? $badgeWidth + 1.6 : 0);

            foreach ($this->wrapText($pdf, (string) ($block['text'] ?? ''), $width, $style, $blockSize, $firstWidth) as $index => $line) {
                $first   = $index === 0;
                $lines[] = [
                    'text'   => $line,
                    'style'  => $style,
                    'color'  => $color,
                    'size'   => $blockSize,
                    'h'      => $height + ($first && $badgeWidth > 0 ? 0.8 : 0),
                    'bar'    => $bar,
                    'offset' => $barOffset + ($first && $badgeWidth > 0 ? $badgeWidth + 1.6 : 0),
                    'badge'  => $first ? $badge : [],
                    'badgeW' => $badgeWidth
                ];
            }
        }

        // Les lignes vides de debut et de fin ne font qu'allonger la cellule
        while (!empty($lines) && $lines[0]['text'] === '' && empty($lines[0]['badge'])) {
            array_shift($lines);
        }
        while (!empty($lines) && end($lines)['text'] === '' && empty(end($lines)['badge'])) {
            array_pop($lines);
        }

        return [
            'lines'    => $lines,
            'align'    => $cell['align'] ?? ($column['align'] ?? 'L'),
            'valign'   => $cell['valign'] ?? $table['valign'],
            'indent'   => $indent,
            'image'    => (!empty($cell['image']) && is_readable($cell['image'])) ? $cell['image'] : '',
            'chip'     => $isChip,
            'chipFill' => $cell['chipFill'] ?? $this->surface
        ];
    }

    /**
     * Coupe un texte en lignes qui tiennent dans la largeur donnee, en respectant ses retours a
     * la ligne. Un mot plus long que la largeur est coupe.
     *
     * @param  TCPDF      $pdf        PDF handler
     * @param  string     $text       Texte
     * @param  float      $width      Largeur disponible
     * @param  string     $style      Style de police
     * @param  float      $size       Taille de police
     * @param  float|null $firstWidth Largeur de la premiere ligne, plus courte quand une pastille la precede
     * @return array                  Lignes
     */
    protected function wrapText($pdf, string $text, float $width, string $style, float $size, ?float $firstWidth = null): array
    {
        $pdf->SetFont('', $style, $size);

        $space = $pdf->GetStringWidth(' ');
        $lines = [];
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $paragraph) {
            $paragraph = trim($paragraph);
            if ($paragraph === '') {
                $lines[] = '';
                continue;
            }

            $line      = '';
            $lineWidth = 0;
            foreach (preg_split('/ +/', $paragraph) as $word) {
                $limit     = (empty($lines) && $firstWidth !== null) ? $firstWidth : $width;
                $wordWidth = $pdf->GetStringWidth($word);
                if ($line !== '' && $lineWidth + $space + $wordWidth <= $limit) {
                    $line      .= ' ' . $word;
                    $lineWidth += $space + $wordWidth;
                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $limit   = $width;
                }

                // Mot plus long que la ligne : coupe au caractere
                while ($wordWidth > $limit && dol_strlen($word) > 1) {
                    $cut = dol_strlen($word) - 1;
                    while ($cut > 1 && $pdf->GetStringWidth(dol_substr($word, 0, $cut)) > $limit) {
                        $cut--;
                    }
                    $lines[]   = dol_substr($word, 0, $cut);
                    $word      = dol_substr($word, $cut);
                    $wordWidth = $pdf->GetStringWidth($word);
                    $limit     = $width;
                }

                $line      = $word;
                $lineWidth = $wordWidth;
            }
            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Hauteur des lignes d'une cellule, de la ligne donnee jusqu'a la fin.
     *
     * @param  array $layout   Cellule mise en lignes
     * @param  int   $nextLine Premiere ligne comptee
     * @return float           Hauteur en mm
     */
    protected function linesHeight(array $layout, int $nextLine): float
    {
        $height = 0;
        foreach (array_slice($layout['lines'], $nextLine) as $line) {
            $height += $line['h'];
        }

        return $height;
    }

    /**
     * Hauteur du contenu restant d'une cellule.
     *
     * @param  array $layout       Cellule mise en lignes
     * @param  int   $nextLine     Premiere ligne restant a ecrire
     * @param  bool  $imagePending Image restant a poser
     * @param  array $table        Reglages du tableau
     * @return float               Hauteur en mm, marges comprises
     */
    protected function cellHeight(array $layout, int $nextLine, bool $imagePending, array $table): float
    {
        $remaining = count($layout['lines']) - $nextLine;
        $height    = $this->linesHeight($layout, $nextLine);
        if ($imagePending) {
            $height += $table['imageSize'] + ($remaining > 0 ? 1 : 0);
        }

        return $height + (2 * self::GRID_PAD_Y);
    }

    /**
     * Hauteur d'une ligne de tableau : celle de sa cellule la plus haute.
     *
     * @param  array $layouts Cellules mises en lignes
     * @param  array $table   Reglages du tableau
     * @return float          Hauteur en mm
     */
    protected function rowHeight(array $layouts, array $table): float
    {
        $height = $table['lineH'] + (2 * self::GRID_PAD_Y);
        foreach ($layouts as $layout) {
            $height = max($height, $this->cellHeight($layout, 0, !empty($layout['image']), $table));
        }

        return $height;
    }

    /**
     * Entete du tableau, a la position courante : libelles en capitales, la couleur d'un niveau
     * en trait sous son libelle, un filet d'encre dessous.
     *
     * @param  TCPDF $pdf     PDF handler
     * @param  array $columns Colonnes
     * @param  array $table   Reglages du tableau
     * @return void
     */
    protected function drawGridHeader($pdf, array $columns, array $table)
    {
        $y      = $pdf->GetY();
        $x      = $this->marge_gauche;
        $height = $table['headerHeight'];
        foreach ($columns as $index => $column) {
            $layout = $table['headerCells'][$index];
            $this->drawGridCell($pdf, $x, $y, $column['width'], $height - 1.5, $layout, 0, count($layout['lines']), false, 'M', $table);

            if (!empty($layout['headerBar'])) {
                $barWidth = min(10, $column['width'] - (2 * self::GRID_PAD_X));
                $pdf->SetFillColor($layout['headerBar'][0], $layout['headerBar'][1], $layout['headerBar'][2]);
                $pdf->RoundedRect($x + (($column['width'] - $barWidth) / 2), $y + $height - 2.2, $barWidth, 1.1, 0.55, '1111', 'F');
            }
            $x += $column['width'];
        }

        $pdf->SetDrawColor($this->ink[0], $this->ink[1], $this->ink[2]);
        $pdf->SetLineWidth(0.45);
        $pdf->Line($this->marge_gauche, $y + $height, $this->marge_gauche + $table['width'], $y + $height);
        $pdf->SetLineWidth(0.2);

        $pdf->SetY($y + $height + 0.6);
    }

    /**
     * Ligne de tableau, coupee entre deux pages si elle est plus haute qu'une page.
     *
     * @param  TCPDF $pdf      PDF handler
     * @param  array $columns  Colonnes
     * @param  array $layouts  Cellules mises en lignes
     * @param  array $table    Reglages du tableau
     * @param  array $rowStyle zebra (fond clair), total (ligne de totaux)
     * @return void
     */
    protected function drawGridRow($pdf, array $columns, array $layouts, array $table, array $rowStyle)
    {
        $nextLines     = [];
        $imagesPending = [];
        foreach ($layouts as $index => $layout) {
            $nextLines[$index]     = 0;
            $imagesPending[$index] = !empty($layout['image']);
        }

        $whole  = true;
        $guard  = 0;
        $header = $table['header'] ? $table['headerHeight'] + 0.6 : 0;
        while ($guard++ < 200) {
            $needed = $table['lineH'] + (2 * self::GRID_PAD_Y);
            foreach ($layouts as $index => $layout) {
                $needed = max($needed, $this->cellHeight($layout, $nextLines[$index], $imagesPending[$index], $table));
            }

            $available = $this->pageBottom($pdf) - $pdf->GetY();
            if ($needed <= $available + 0.01) {
                $this->drawGridChunk($pdf, $columns, $layouts, $nextLines, $imagesPending, $needed, $whole ? '' : 'T', $table, $rowStyle);
                return;
            }

            // Une ligne qui tient sur une page n'est pas coupee : elle passe entiere a la suivante
            $fullPage = $this->pageBottom($pdf) - $this->marge_haute - $header;
            if (($whole && $needed <= $fullPage) || $available < (2 * self::GRID_PAD_Y) + (3 * $table['lineH'])) {
                $this->newPage($pdf);
                if ($table['header']) {
                    $this->drawGridHeader($pdf, $columns, $table);
                }
                continue;
            }

            $this->drawGridChunk($pdf, $columns, $layouts, $nextLines, $imagesPending, $available, 'T', $table, $rowStyle);
            $whole = false;
            $this->newPage($pdf);
            if ($table['header']) {
                $this->drawGridHeader($pdf, $columns, $table);
            }
        }
    }

    /**
     * Partie d'une ligne de tableau, sur la hauteur donnee : chaque cellule y ecrit les lignes
     * qui y tiennent et garde les autres pour la page suivante.
     *
     * @param  TCPDF  $pdf           PDF handler
     * @param  array  $columns       Colonnes
     * @param  array  $layouts       Cellules mises en lignes
     * @param  array  $nextLines     Premiere ligne restant a ecrire, par cellule (mise a jour)
     * @param  array  $imagesPending Image restant a poser, par cellule (mise a jour)
     * @param  float  $height        Hauteur de la partie
     * @param  string $valign        Alignement vertical impose, vide pour celui des cellules
     * @param  array  $table         Reglages du tableau
     * @param  array  $rowStyle      zebra (fond clair), total (ligne de totaux)
     * @return void
     */
    protected function drawGridChunk($pdf, array $columns, array $layouts, array &$nextLines, array &$imagesPending, float $height, string $valign, array $table, array $rowStyle)
    {
        $y = $pdf->GetY();
        $x = $this->marge_gauche;

        if (!empty($rowStyle['zebra'])) {
            $pdf->SetFillColor($this->surface[0], $this->surface[1], $this->surface[2]);
            $pdf->Rect($x, $y, $table['width'], $height, 'F');
        }
        if (!empty($rowStyle['total'])) {
            $pdf->SetDrawColor($this->ink[0], $this->ink[1], $this->ink[2]);
            $pdf->SetLineWidth(0.3);
            $pdf->Line($x, $y, $x + $table['width'], $y);
            $pdf->SetLineWidth(0.2);
        }

        foreach ($columns as $index => $column) {
            $layout = $layouts[$index];
            $usable = $height - (2 * self::GRID_PAD_Y);

            $withImage = $imagesPending[$index] && ($table['imageSize'] <= $usable + 0.01);
            if ($withImage) {
                $usable -= $table['imageSize'] + 1;
            }

            // Les lignes qui tiennent, chacune avec sa hauteur
            $count = 0;
            $used  = 0;
            for ($line = $nextLines[$index]; $line < count($layout['lines']); $line++) {
                if ($used + $layout['lines'][$line]['h'] > $usable + 0.01) {
                    break;
                }
                $used += $layout['lines'][$line]['h'];
                $count++;
            }

            $this->drawGridCell($pdf, $x, $y, $column['width'], $height, $layout, $nextLines[$index], $count, $withImage, $valign ?: $layout['valign'], $table);

            $nextLines[$index] += $count;
            if ($withImage) {
                $imagesPending[$index] = false;
            }
            $x += $column['width'];
        }

        if (empty($rowStyle['total'])) {
            $this->hairline($pdf, $y + $height);
        }

        $pdf->SetY($y + $height);
    }

    /**
     * Contenu d'une cellule : image puis lignes de texte, avec leurs traits et leurs pastilles.
     *
     * @param  TCPDF  $pdf       PDF handler
     * @param  float  $x         Abscisse
     * @param  float  $y         Ordonnee
     * @param  float  $width     Largeur
     * @param  float  $height    Hauteur
     * @param  array  $layout    Cellule mise en lignes
     * @param  int    $from      Premiere ligne a ecrire
     * @param  int    $count     Nombre de lignes a ecrire
     * @param  bool   $withImage Poser l'image de la cellule
     * @param  string $valign    T ou M
     * @param  array  $table     Reglages du tableau
     * @return void
     */
    protected function drawGridCell($pdf, float $x, float $y, float $width, float $height, array $layout, int $from, int $count, bool $withImage, string $valign, array $table)
    {
        $lines   = array_slice($layout['lines'], $from, $count);
        $content = array_sum(array_column($lines, 'h')) + ($withImage ? $table['imageSize'] + ($count > 0 ? 1 : 0) : 0);
        $top     = $y + self::GRID_PAD_Y;
        if ($valign == 'M') {
            $top = $y + max(self::GRID_PAD_Y, ($height - $content) / 2);
        }

        if ($withImage) {
            $imageSize = $table['imageSize'];
            $pdf->Image($layout['image'], $x + (($width - $imageSize) / 2), $top, $imageSize, $imageSize, '', '', '', false, 300, '', false, false, 0, 'CM');
            $top += $imageSize + 1;
        }

        $left  = $x + self::GRID_PAD_X + $layout['indent'];
        $inner = $width - (2 * self::GRID_PAD_X) - $layout['indent'];
        foreach ($lines as $lineData) {
            if (!empty($lineData['gap'])) {
                $top += $lineData['h'];
                continue;
            }

            $color = $lineData['color'] ?: $this->inkSoft;
            $pdf->SetFont('', $lineData['style'], $lineData['size']);

            if ($layout['chip']) {
                // Pastille arrondie, centree dans la cellule
                $chipHeight = $lineData['h'] - 0.6;
                $chipWidth  = min($inner, max(self::CHIP_MIN_WIDTH, $pdf->GetStringWidth($lineData['text']) + 4));
                $chipX      = $left + (($inner - $chipWidth) / 2);
                $pdf->SetFillColor($layout['chipFill'][0], $layout['chipFill'][1], $layout['chipFill'][2]);
                $pdf->RoundedRect($chipX, $top + 0.3, $chipWidth, $chipHeight, min($chipHeight / 2, 2.4), '1111', 'F');
                $pdf->SetTextColor($color[0], $color[1], $color[2]);
                $pdf->SetXY($chipX, $top + 0.3);
                $pdf->Cell($chipWidth, $chipHeight, $lineData['text'], 0, 0, 'C');
                $top += $lineData['h'];
                continue;
            }

            // Trait de couleur sur toute la hauteur du bloc : les lignes se suivent, les traits aussi
            if (!empty($lineData['bar'])) {
                $pdf->SetFillColor($lineData['bar'][0], $lineData['bar'][1], $lineData['bar'][2]);
                $pdf->Rect($left, $top, 0.9, $lineData['h'], 'F');
            }

            if (!empty($lineData['badge'])) {
                $badge       = $lineData['badge'];
                $badgeHeight = min(4.2, $lineData['h'] - 0.4);
                $badgeX      = $left + (!empty($lineData['bar']) ? 2.6 : 0);
                $badgeY      = $top + (($lineData['h'] - $badgeHeight) / 2);
                $pdf->SetFillColor($badge['fill'][0], $badge['fill'][1], $badge['fill'][2]);
                $pdf->RoundedRect($badgeX, $badgeY, $lineData['badgeW'], $badgeHeight, $badgeHeight / 2, '1111', 'F');
                $pdf->SetFont('', 'B', 5.6);
                $pdf->SetTextColor($badge['ink'][0], $badge['ink'][1], $badge['ink'][2]);
                $pdf->SetXY($badgeX, $badgeY);
                $pdf->Cell($lineData['badgeW'], $badgeHeight, $badge['text'], 0, 0, 'C');
                $pdf->SetFont('', $lineData['style'], $lineData['size']);
            }

            $pdf->SetTextColor($color[0], $color[1], $color[2]);
            $pdf->SetXY($left + $lineData['offset'], $top);
            $pdf->Cell($inner - $lineData['offset'], $lineData['h'], $lineData['text'], 0, 0, $layout['align']);
            $top += $lineData['h'];
        }

        $pdf->SetTextColor(0, 0, 0);
    }

    /**
     * Cotation d'un risque, en pastille de la couleur de son niveau.
     *
     * @param  string $cotation Cotation, telle que la rend Risk::getCotationLabel()
     * @param  int    $level    Niveau de 1 a 4
     * @return array            Cellule
     */
    protected function cotationChip(string $cotation, int $level): array
    {
        return ['chip' => true, 'text' => $cotation, 'style' => 'B', 'chipFill' => $this->levelBg[$level] ?? $this->levelBg[1], 'color' => $this->levelText[$level] ?? $this->levelText[1]];
    }

    /**
     * Paragraphe de texte courant, coupe aux sauts de page par TCPDF.
     *
     * @param  TCPDF  $pdf   PDF handler
     * @param  string $text  Texte
     * @param  float  $size  Taille de police
     * @param  string $style Style de police
     * @param  array  $color Couleur du texte, l'encre courante par defaut
     * @return void
     */
    protected function text($pdf, string $text, float $size, string $style = '', array $color = [])
    {
        if (!dol_strlen($text)) {
            return;
        }

        $color = $color ?: $this->inkSoft;

        $pdf->SetFont('', $style, $size);
        $pdf->SetTextColor($color[0], $color[1], $color[2]);
        $pdf->SetX($this->marge_gauche);
        $pdf->MultiCell($this->contentWidth($pdf), $this->lineHeight($size), $text, 0, 'L');
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(2);
    }

    /**
     * Texte brut d'un contenu saisi a l'editeur : les retours a la ligne et les puces sont
     * gardes, les balises et les entites retirees.
     *
     * @param  string $html Contenu
     * @return string       Texte
     */
    protected function plainText(string $html): string
    {
        return digiriskstandard_html_to_text($html);
    }

    /**
     * Actions d'un risque, chacune lisible d'un coup d'oeil : une pastille d'etat devant son
     * libelle (en cours avec son avancement, en retard, terminee), un trait de la meme couleur sur
     * toute sa hauteur, puis ses details sur une ligne plus discrete. Les actions en cours passent
     * avant les terminees, les plus en retard en tete.
     *
     * Les reglages sont ceux du gabarit ODT : reference, responsable, dates et budget masquables,
     * actions soldees detaillees ou seulement comptees, avancement calcule sur le temps passe.
     *
     * @param  array     $tasks       Actions du risque
     * @param  Translate $outputLangs Lang object
     * @param  bool      $showDone    Detailler les actions soldees, sinon les compter
     * @return array                  Blocs d'une cellule de gridTable()
     * @throws Exception
     */
    protected function taskBlocks(array $tasks, Translate $outputLangs, bool $showDone): array
    {
        $none = [['text' => $outputLangs->transnoentities('DigiriskDuClassicNoAction'), 'style' => 'I', 'color' => $this->inkMuted]];
        if (empty($tasks)) {
            return $none;
        }

        $now   = dol_now();
        $items = [];
        foreach ($tasks as $task) {
            $progress = (float) $task->progress;
            if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_CALCULATED_PROGRESS') && !empty($task->planned_workload)) {
                $timeSpent = $task->getSummaryOfTimeSpent();
                if (($timeSpent['total_duration'] ?? 0) > 0) {
                    $progress = round($timeSpent['total_duration'] / $task->planned_workload * 100, 2);
                }
            }
            $done    = $progress >= 100;
            $items[] = ['task' => $task, 'progress' => $progress, 'done' => $done, 'late' => !$done && !empty($task->datee) && $task->datee < $now];
        }

        usort($items, function ($first, $second) {
            return [$first['done'], $first['task']->datee ?: PHP_INT_MAX] <=> [$second['done'], $second['task']->datee ?: PHP_INT_MAX];
        });

        $hiddenDone = 0;
        $blocks     = [];
        foreach ($items as $item) {
            if ($item['done'] && !$showDone) {
                $hiddenDone++;
                continue;
            }

            $state = $item['done'] ? 'done' : ($item['late'] ? 'late' : 'ongoing');
            $badge = $this->taskBadge($state, $outputLangs, $item['done'] ? '' : round($item['progress']) . ' %');

            if (!empty($blocks)) {
                $blocks[] = ['gap' => 2.2];
            }
            $blocks[] = ['text' => (string) $item['task']->label, 'style' => 'B', 'color' => $this->ink, 'bar' => $badge['ink'], 'badge' => $badge];

            $details = $this->taskDetails($item['task'], $outputLangs);
            if (dol_strlen($details)) {
                $blocks[] = ['text' => $details, 'size' => 6.6, 'color' => $this->inkMuted, 'bar' => $badge['ink']];
            }
            $description = $this->plainText((string) $item['task']->description);
            if (dol_strlen($description)) {
                $blocks[] = ['text' => $description, 'size' => 6.6, 'style' => 'I', 'color' => $this->inkSoft, 'bar' => $badge['ink']];
            }
        }

        // Actions soldees non detaillees par reglage : leur nombre seulement
        if ($hiddenDone > 0) {
            if (!empty($blocks)) {
                $blocks[] = ['gap' => 2.2];
            }
            $badge    = $this->taskBadge('done', $outputLangs);
            $blocks[] = ['text' => $outputLangs->transnoentities('DigiriskDuClassicDoneHidden', (string) $hiddenDone), 'size' => 6.6, 'color' => $this->inkMuted, 'bar' => $badge['ink'], 'badge' => $badge];
        }

        return !empty($blocks) ? $blocks : $none;
    }

    /**
     * Pastille d'etat d'une action : bleue en cours, rouge en retard, verte terminee.
     *
     * @param  string    $state       ongoing, late ou done
     * @param  Translate $outputLangs Lang object
     * @param  string    $suffix      Avancement ajoute au libelle
     * @return array                  ['text', 'fill', 'ink']
     */
    protected function taskBadge(string $state, Translate $outputLangs, string $suffix = ''): array
    {
        $states = [
            'ongoing' => ['key' => 'DigiriskDuClassicTaskOngoing', 'color' => $this->accent],
            'late'    => ['key' => 'DigiriskDuClassicTaskLate', 'color' => $this->accentWarn],
            'done'    => ['key' => 'DigiriskDuClassicTaskDone', 'color' => $this->accentAlt]
        ];
        $state = $states[$state] ?? $states['ongoing'];

        return [
            'text' => dol_strtoupper($outputLangs->transnoentities($state['key'])) . (dol_strlen($suffix) ? ' · ' . $suffix : ''),
            'fill' => $this->tint($state['color'], 0.85),
            'ink'  => $state['color']
        ];
    }

    /**
     * Details d'une action sur une ligne : reference, responsable, dates, budget, contacts.
     *
     * @param  object    $task        Tache du plan d'actions
     * @param  Translate $outputLangs Lang object
     * @return string                 Details separes par des points, vide s'il n'y en a aucun
     * @throws Exception
     */
    protected function taskDetails($task, Translate $outputLangs): string
    {
        global $conf;

        $parts = [];
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_REF_IN_DOCUMENT') && !empty($task->ref)) {
            $parts[] = $task->ref;
        }

        // Le responsable d'une tache est son contact interne TASKEXECUTIVE
        if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_RESPONSIBLE_IN_DOCUMENT')) {
            $responsibles = [];
            $contacts     = $task->liste_contact(-1, 'internal');
            foreach (is_array($contacts) ? $contacts : [] as $contact) {
                if ($contact['code'] == 'TASKEXECUTIVE') {
                    $responsibles[] = trim($contact['firstname'] . ' ' . $contact['lastname']);
                }
            }
            if (!empty($responsibles)) {
                $parts[] = $outputLangs->transnoentities('Responsible') . ' : ' . implode(', ', $responsibles);
            }
        }

        if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_DATE_IN_DOCUMENT')) {
            // Start and deadline typed in the input timezone, read back in it ('auto') as the risk card does (#5827); the
            // creation date, shown when there is no start, is an instant and stays in the timezone of the user
            if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_START_DATE') && !empty($task->dateo)) {
                $parts[] = $outputLangs->transnoentities('DateStart') . ' : ' . dol_print_date($task->dateo, 'dayreduceformat', 'auto', $outputLangs);
            } elseif (!empty($task->datec)) {
                $parts[] = $outputLangs->transnoentities('DateStart') . ' : ' . dol_print_date($task->datec, 'dayreduceformat', 'tzuser', $outputLangs);
            }
            if (getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_END_DATE') && !empty($task->datee)) {
                $parts[] = $outputLangs->transnoentities('Deadline') . ' : ' . dol_print_date($task->datee, 'dayreduceformat', 'auto', $outputLangs);
            }
        }

        if (!getDolGlobalInt('DIGIRISKDOLIBARR_TASK_HIDE_BUDGET_IN_DOCUMENT')) {
            $parts[] = $outputLangs->transnoentities('Budget') . ' : ' . price((float) $task->budget_amount, 0, $outputLangs, 1, 0, 0, $conf->currency);
        }

        // Initiales des contacts de l'action, comme dans le gabarit. Une personne a la fois responsable et
        // intervenant figure deux fois dans la liste des contacts : elle n'est comptee qu'une fois
        $initials   = [];
        $contactIds = $task->getListContactId();
        if (is_array($contactIds) && !empty($contactIds)) {
            $userTmp = new User($this->db);
            foreach (array_unique($contactIds) as $contactId) {
                if ($userTmp->fetch($contactId) > 0) {
                    $initials[] = dol_strtoupper(dol_substr((string) $userTmp->firstname, 0, 1) . dol_substr((string) $userTmp->lastname, 0, 1));
                }
            }
        }
        $initials = array_filter($initials);
        if (!empty($initials)) {
            $parts[] = $outputLangs->transnoentities('ContactsAction') . ' : ' . implode(', ', $initials);
        }

        return implode('  ·  ', $parts);
    }
}
