# [Digirisk] [23.12.0] - Onglets regroupés - Effectif exposé dans le document unique

Description : les fiches tiennent sur une ligne d'onglets. La page société passe de 15 onglets à 5, et la fiche d'un groupement ou d'une unité de travail de 18 à 6. Le document unique et les fiches GP/UT indiquent l'effectif exposé de chaque groupement ou unité de travail, et les menus d'ajout de tags se cherchent.

**Cette version demande Saturne 23.12.0 ou supérieur.**

## Nouvelles fonctionnalités et innovations

### Onglets regroupés

* Les onglets de même nature sont réunis sous un seul onglet. Ouvrir un groupe affiche ses onglets en pastilles juste en dessous, celui de la page en surbrillance. Les pages et leurs adresses ne changent pas.
* **Page société** : Information · Évaluation (bibliothèque des risques, groupes d'exposition, risques psychosociaux, questionnaires RPS) · Documents (document unique, rapport d'évolution, risques PRO et ENV, affichage légal, diffusion d'informations, registre des accidents bénins) · Événements · Diffusion.
* **Fiche d'un groupement ou d'une unité de travail** : Risques (risques, risques environnementaux, signalisations, DigiAI, archives) · Suivi (accidents, registres, évaluateurs) · Fiche (fiche, information, fiche de poste, produits et services) · Documents (listing des risques, environnement, fichiers joints) · Événements · Diffusion.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.12.0/onglets-societe.png" alt="Page société : cinq onglets (Information, Évaluation, Documents, Événements, Diffusion), le groupe Documents ouvert et ses sept sous-onglets en pastilles, Document unique en surbrillance">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.12.0/onglets-gp.png" alt="Fiche d'un groupement : six onglets (Risques, Suivi, Fiche, Documents, Événements, Diffusion), le groupe Risques ouvert sur Risques, Risques environnementaux, Signalisations, DigiAI et Archives">

### Groupes d'exposition

* Le document unique indique, sous chaque groupement ou unité de travail de l'organigramme où travaille au moins un groupe d'exposition, l'effectif exposé et le détail par groupe : part, effectif du groupe et nombre de personnes qui en découlent.
* Les fiches de groupement et d'unité de travail affichent le même bloc sous la description.
* Les modèles par défaut, ODT comme PDF, sont à jour. Un modèle ODT personnalisé n'affiche rien de plus tant qu'il ne reprend pas ces nouvelles balises.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.12.0/effectif-expose-du.png" alt="Organigramme du document unique : sous l'unité de travail UT1, la ligne « Effectif exposé : 8 (Agents d'entretien : 100 % de 6 pers., soit 6 ; Personnel administratif : 50 % de 4 pers., soit 2) »">

### Tags

* Le menu d'ajout d'un tag (fiche ticket, fiche tâche, tableaux kanban du plan d'action et des tickets) propose un champ de recherche dès 9 tags. La recherche ignore les majuscules et les accents (« incivilite » trouve « Incivilités »), Entrée ajoute le premier tag trouvé et Échap ferme le menu.
* La liste des tags défile dans un menu de hauteur limitée, le champ de recherche restant en haut.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.12.0/tags-recherche.png" width="30%" alt="Menu d'ajout d'un tag ouvert sur une fiche ticket : la recherche « acc » ne garde que Accident bénin, Accident du travail, Accident et Presqu'accident">

### Tickets

* Dans Configuration → Tickets, un bouton **Régénérer** recrée le QR code de l'interface publique. Il corrige un QR code généré avec une version précédente, qui pouvait encoder une mauvaise adresse ou une mauvaise taille. Si le service de génération ne répond pas, un message le dit et le QR code existant est conservé.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.12.0/qr-regenerer.png" width="60%" alt="Configuration des tickets : le QR code de l'interface publique déjà généré, avec son bouton de téléchargement et le bouton Régénérer">

## Améliorations & corrections

### Tickets

* Le ticket public affiche de nouveau sa zone de signature : elle avait disparu, et le bouton Envoyer restait désactivé.
* La date de déclaration de la fiche ticket s'affiche et se modifie avec son heure, dans le fuseau de l'utilisateur. Ouvrir le sélecteur de date sans rien changer ne la remet plus à minuit.
* L'interface publique traduit dans la langue du navigateur les libellés laissés par défaut dans Configuration → Tickets : titres des deux listes de catégories et page multi-société.
* La conversion en PDF depuis la fiche ticket ne traite plus que les documents Digirisk : un document GMAO de la même fiche se convertit de nouveau.

### Document unique et documents

* Le mode d'emploi du document unique reprend le cadre réglementaire issu de la relecture juridique (articles R. 4121-1 à 4, décret n° 2022-395), et la phrase sur les risques psychosociaux du modèle ODT est corrigée.
* L'intertitre « Qui peut consulter le document unique » ne reste plus seul en bas de page, séparé de ses pastilles.
* Une fiche de groupement ou d'unité de travail sans description affiche « N/A », comme le document unique, au lieu de la balise brute.
* Le modèle « Fiche de Groupement PDF », qui échouait toujours, n'est plus proposé.

### Plans de prévention

* Sans inspection commune préalable, le plan de prévention n'affirme plus qu'elle a eu lieu « en date du N/A ». Inspection datée, inspection sans date et inspection à prévoir ont chacune leur phrase.
* La date de l'inspection commune garde le bon fuseau horaire, en ODT comme en PDF.

### Risques

* La fenêtre d'import des risques partagés range les risques de chaque élément par cotation décroissante, comme les listes de risques, et sa pastille de cotation affiche les nombres à deux chiffres en entier.
* Les risques des groupements et unités de travail placés sous un groupement mis à la corbeille ne sont plus comptés dans les graphiques du tableau de bord.

### Module

* Le widget d'accueil « Document unique », disparu depuis longtemps, est retiré à l'activation : l'accueil n'écrit plus « Failed to load box » dans les journaux.
* Compatibilité PHP 8.4 et Dolibarr 24 du widget d'accueil et de l'année des tickets.

## Testez les nouveautés maintenant

**Allez tester les onglets regroupés de la page société et des fiches GP/UT sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.11.0](https://github.com/Evarisk/Digirisk/compare/23.11.0...23.12.0) et 23.12.0

* [#5943] [IHM] fix: la pastille de cotation de la fenêtre d'import des risques partagés affiche les nombres à deux chiffres en entier [`47908661`](https://github.com/Evarisk/Digirisk/commit/47908661)
* [#2610] [Risk] fix: la fenêtre d'import des risques partagés range les risques de chaque élément par cotation décroissante [`6a07d7bd`](https://github.com/Evarisk/Digirisk/commit/6a07d7bd)
* [#2623] [PreventionPlan] fix: la date de l'inspection commune garde le fuseau de chaque document (ODT : celui du serveur, PDF : celui de l'utilisateur) [`341584d1`](https://github.com/Evarisk/Digirisk/commit/341584d1)
* [#2623] [PreventionPlan] fix: sans inspection commune préalable, le plan de prévention n'écrit plus qu'elle a eu lieu « en date du N/A » [`0d2873da`](https://github.com/Evarisk/Digirisk/commit/0d2873da)
* [#5939] [IHM] feat: onglets de la page société et des fiches GP/UT regroupés, sous-onglets sous la barre [`98f0e68a`](https://github.com/Evarisk/Digirisk/commit/98f0e68a)
* [#5935] [Document] fix: description vide d'une fiche GP/UT affichée « N/A » comme dans le DU, au lieu de la balise {object_description} [`5ecbc0b1`](https://github.com/Evarisk/Digirisk/commit/5ecbc0b1)
* [#5936] [Module] fix: « Fiche de Groupement PDF » n'est plus inscrit, il n'a jamais eu de classe et sa génération échouait toujours [`5f63c329`](https://github.com/Evarisk/Digirisk/commit/5f63c329)
* [#5837] [Document] fix: bloc de l'effectif exposé des fiches aligné à gauche (style PExposure), le style justifié de la description étirait ses lignes [`531d4be6`](https://github.com/Evarisk/Digirisk/commit/531d4be6)
* [#5837] [Document] feat: effectif exposé des groupes d'exposition dans le document unique et les fiches GP/UT [`3085d627`](https://github.com/Evarisk/Digirisk/commit/3085d627)
* [#4685] [Document] fix: l'intertitre « Qui peut consulter le document unique » reste avec ses pastilles [`20635062`](https://github.com/Evarisk/Digirisk/commit/20635062)
* [#4685] [Document] fix: cadre réglementaire du mode d'emploi du DU repris de la relecture juridique, phrase RPS du gabarit ODT corrigée [`741f3e51`](https://github.com/Evarisk/Digirisk/commit/741f3e51)
* [#5928] [Module] fix: remove the stale Home box box_riskassessmentdocument on activation [`75043ba7`](https://github.com/Evarisk/Digirisk/commit/75043ba7)
* [#4082] [Dashboard] fix: risks of the GP/UT under a groupment put in the bin no longer counted by the risk graphs [`95878f45`](https://github.com/Evarisk/Digirisk/commit/95878f45)
* [#4585] [Ticket] fix: declaration date of the ticket card shown and edited with its hour, in the timezone of the user [`1b1f9b3a`](https://github.com/Evarisk/Digirisk/commit/1b1f9b3a)
* [#5924] [Tags] feat: search field in the add-a-tag dropdowns when the tags are many [`4c8035a2`](https://github.com/Evarisk/Digirisk/commit/4c8035a2)
* Fix PHP 8.4 / Dolibarr 24 Home box and ticket year helpers. [`c80351ae`](https://github.com/Evarisk/Digirisk/commit/c80351ae)
* [#5909] [Ticket] fix: labels of Configuration → Tickets left to their default translated on the public interface [`5727cbec`](https://github.com/Evarisk/Digirisk/commit/5727cbec)
* [#5915] [Ticket] fix: zone de signature du ticket public absente depuis isAwaitingSignature() de Saturne [`49a8f0c0`](https://github.com/Evarisk/Digirisk/commit/49a8f0c0)
* [#5918] [Ticket] add: bouton Régénérer pour le QR code de l'interface publique, et message d'erreur si quickchart ne répond pas [`8959bb86`](https://github.com/Evarisk/Digirisk/commit/8959bb86)
* [#5916] [Ticket] fix: la taille du QR code de l'interface publique part en paramètre de quickchart, plus dans l'adresse encodée [`fabd6de4`](https://github.com/Evarisk/Digirisk/commit/fabd6de4)
* [#5913] [Ticket] fix: la conversion PDF de la fiche ticket ne traite que les documents Digirisk [`51510940`](https://github.com/Evarisk/Digirisk/commit/51510940)
