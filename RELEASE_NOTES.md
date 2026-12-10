# [Digirisk] [23.13.0] - Revue des évaluations de risques - Document unique généré en arrière-plan

Description : Digirisk signale les risques à réévaluer (action terminée, évaluation trop ancienne) et vous laisse les confirmer en un clic. Le document unique se génère pendant que vous continuez à travailler, la déclaration publique d'un ticket est pensée pour le téléphone, et l'évaluation des risques psychosociaux se complète : consolidation en lot, questions reformulables, import de la grille de l'INRS.

**Cette version demande Saturne 23.14.0 ou supérieur.**

**Le document unique se génère maintenant en PDF : son modèle ODT est retiré.** Le modèle « DU PDF » le remplace d'office, avec les mêmes chapitres, les mêmes tableaux et les mêmes données, sans LibreOffice. **Si vous aviez personnalisé le gabarit ODT du document unique, il n'est plus proposé à la génération** : le fichier n'est pas supprimé, et vos documents uniques déjà générés en ODT restent dans la liste. Les autres documents (fiches GP/UT, plans de prévention, permis de feu, listings, affichage légal…) gardent leurs gabarits ODT, personnalisés compris.

## 🎬 La nouveauté en vidéo

<a href="https://youtu.be/Hhx1GC9y4-w"><img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/video_poster_23.13.0.jpeg" alt="Digirisk 23.13.0 en vidéo (61 s) : revue des évaluations de risques, document unique généré en arrière-plan"></a>

*Cliquez sur l'image pour voir la vidéo sur YouTube (61 s).*

## Nouvelles fonctionnalités et innovations

### Revue des évaluations de risques

* Deux nouvelles tuiles en tête de la liste des risques : ceux dont **une action s'est terminée depuis la dernière évaluation**, et ceux qui **n'ont pas été réévalués depuis plus de 12 mois**. Un clic sur une tuile, ou le filtre « Revue des évaluations » de la colonne Cotation, n'affiche que ceux-là.
* Un risque évalué il y a trop longtemps porte un bandeau : **Toujours d'actualité** confirme l'évaluation en un clic, **Réévaluer** en ouvre une nouvelle. La confirmation enregistre la même évaluation à la date du jour, l'ancienne passe dans l'historique, et l'agenda en garde la trace.
* Quand une action de prévention vient de se terminer, le bandeau devient « Tâche terminée : réévaluer le risque ? ».
* Pour une revue annuelle, cochez les risques voulus et choisissez « Confirmer : toujours d'actualité » : tous sont confirmés d'un coup.
* Le tableau de bord reçoit un widget « Revue des évaluations », et l'onglet Information d'un groupement ou d'une unité de travail les deux mêmes chiffres, cliquables.
* Le délai de revue, 12 mois par défaut, se règle dans Configuration → Évaluation → Document unique.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/revue-evaluations.png" alt="Liste des risques filtrée par la tuile « Action terminée depuis la dernière évaluation » : sur deux risques, un bandeau vert « Tâche terminée : réévaluer le risque ? » avec le bouton « Réévaluer », à côté des tâches terminées">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/revue-en-masse.png" alt="Liste des risques filtrée par la tuile « Non réévalués depuis plus de 12 mois (68 %) » : des risques cochés, l'action « Confirmer : toujours d'actualité » et, sur chaque ligne, un bandeau orange avec les boutons « Toujours d'actualité » et « Réévaluer »">

### Document unique généré en arrière-plan

* Le bouton « Générer » rend la main tout de suite : vous pouvez changer de page, la génération continue sur le serveur. Une pastille en bas à droite de l'écran la suit (« Étape 9 / 17 »), d'une page à l'autre, puis propose le téléchargement.
* « Voir plus » ouvre le détail : une étape par groupement et unité de travail, chacune avec sa fiche à télécharger dès qu'elle est prête, puis le document unique et son archive. Vous pouvez arrêter en route, et une génération interrompue reprend sans refaire ce qui est fait.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/du-pastille.png" width="75%" alt="Onglet Documents de la société : en bas à droite, la pastille « Document unique » avec sa barre de progression, « Étape 9 / 17 » et le bouton « Voir plus »">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/du-generation.png" width="60%" alt="Détail de la génération du document unique : 8 étapes sur 17, les fiches des unités de travail déjà prêtes à télécharger, celle en cours, celles à venir, et les boutons « Arrêter » et « Réduire »">

### Groupes d'exposition dans les documents

* Le document unique liste les groupes d'exposition dans un tableau, avec leur effectif et leur répartition sur les groupements et unités de travail : pastille verte à 100 %, orange en dessous, rouge au-delà.
* Sous le nom d'un groupement ou d'une unité de travail, le document unique et les fiches GP/UT indiquent les personnes présentes : « 25 % de l'effectif, soit 3 personne(s) sur 12 ».
* Une option de la configuration, coupée par défaut, refuse une répartition qui dépasse 100 %.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/du-groupes-exposition.png" width="75%" alt="Extrait du document unique : le tableau « Répartition des groupes sur les GP/UT » avec l'effectif de quatre groupes et leur répartition, trois à 100 % en vert et un à 80 % en orange">

### Risques psychosociaux (RPS)

* **La cotation d'un risque psychosocial est maintenant une moyenne.** Elle retenait jusqu'ici le critère le plus grave de chaque facteur. À la mise à jour, l'évaluation en cours de chaque unité est recalculée ; les précédentes gardent leur cotation. L'option « Coter les RPS au niveau le plus élevé » de la configuration revient à l'ancien calcul.
* Les anciens risques psychosociaux, un par facteur, se **consolident en lot** depuis l'onglet Risques psychosociaux de la société : toutes les unités concernées, ou celles que vous cochez. Un récapitulatif demande confirmation, un compte rendu suit, et les anciens risques partent aux archives.
* La fenêtre « Gérer les critères » accepte vos **questions complémentaires** et laisse **reformuler les 26 questions de l'INRS** avec les mots de l'entreprise. Le numéro, le facteur et le sens de chaque critère ne changent pas, et le texte de l'INRS se rétablit d'un clic.
* Une action de prévention déjà au plan se **rattache au risque psychosocial d'une unité** : cherchez sa référence ou son libellé au lieu de la recréer. Elle apparaît dans la liste des risques et dans le document unique, et se délie de la même façon.
* Les anciennes fenêtres d'ajout (8 ou 26 risques d'un coup) ne sont plus proposées par défaut : chaque unité n'a qu'un risque psychosocial. Un interrupteur de la configuration des risques les rétablit.
* Les événements d'une unité de travail gardent l'historique de sa qualification : concernée, non concernée et pour quel motif.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-consolidation.png" width="75%" alt="Onglet Risques psychosociaux de la société : la qualification et la cotation de chaque unité de travail, et en bas le bandeau « 2 unités de travail portent encore 16 risques psychosociaux de l'ancienne méthode » avec le bouton « Consolider ces unités… »">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-criteres.png" width="75%" alt="Fenêtre des critères d'évaluation des risques psychosociaux : le formulaire d'une question complémentaire sur le télétravail et l'isolement, puis les questions de l'INRS avec leur crayon pour les reformuler">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-action-existante.png" width="75%" alt="Bloc Risques psychosociaux d'une unité de travail : dans les actions de prévention, la recherche « sensibilisation » propose une action déjà au plan, à rattacher">

### Questionnaires RPS

* Chaque unité de travail d'une session a **son lien et son QR code**, et un nombre de réponses attendu, proposé d'après son effectif exposé.
* Chaque session choisit ses questions : la **grille complète** (26 questions, une dizaine de minutes) ou **« Faire le point »** (6 questions, deux à trois minutes).
* Sous chaque unité, un histogramme montre la répartition des réponses critère par critère. Sous 10 réponses, la médiane remplace la moyenne : une réponse isolée ne fait pas basculer le niveau. Une réponse peut être relue et supprimée.
* Les sessions d'une même année se rejoignent en une **moyenne commune** par unité, sondages DigiQuali compris, à reporter dans l'évaluation. Le document unique reprend ces résultats dans un chapitre dédié.
* La grille Excel de l'INRS remplie en groupe de travail **s'importe dans l'évaluation** : les réponses cochées et les notes sont reprises, à relire avant d'enregistrer.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-questionnaires.png" width="75%" alt="Session de questionnaires RPS : le lien et le QR code à transmettre aux salariés, les cinq réponses d'une unité de travail, leur histogramme par niveau, et la médiane de chaque critère">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-moyenne-commune.png" width="75%" alt="Moyenne commune 2026 : pour quatre unités de travail, les réponses de l'année, les six facteurs, la moyenne et le bouton « Reporter »">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/rps-import-grille.png" width="75%" alt="Fenêtre d'évaluation des risques psychosociaux : le bouton « Importer la grille Excel remplie » au-dessus des critères de la grille de l'INRS">

### Déclaration publique sur le téléphone

* Le formulaire de déclaration est pensé pour le téléphone : registres et catégories en tuiles, deux par ligne, champs lisibles sans zoomer, bouton d'envoi pleine largeur, et une page nettement plus courte.
* **Photos** et **notes vocales** ont chacune leur champ, affiché et rendu obligatoire séparément pour chaque catégorie. Les catégories déjà configurées gardent leur réglage.
* La date et l'heure de la déclaration se saisissent dans un seul champ.
* Les libellés personnalisés de l'interface publique se saisissent langue par langue.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/declaration-register.png" width="32%" alt="Déclaration publique sur un téléphone : registres et catégories en tuiles, deux par ligne, « Santé et sécurité au travail » et « Accident bénin » choisis">
<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/declaration-form.png" width="32%" alt="Suite du formulaire : message rempli, boutons de l'appareil photo et de la galerie, bouton d'enregistrement d'une note vocale">
<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/declaration-send.png" width="32%" alt="Fin du formulaire : unité de travail, lieu, date et heure de la déclaration dans un seul champ, et bouton « Envoyer » sur toute la largeur">

### Tickets

* **Actions curatives** : un troisième type d'action, à côté des correctives et des préventives, pour ce qui se fait tout de suite (soins, balisage…).
* **Fiche ticket en PDF**, refaite au format portrait : déclaration et photos, analyse QQOQCCP, actions et leur avancement, historique et signature.
* L'agenda du ticket note la valeur avant et après quand une étiquette ou le message change, et la création d'une action avec son type, sa référence et son détail.
* Configuration d'une catégorie : l'aperçu de l'interface publique s'agrandit, une barre règle sa largeur, et un champ ajouté se modifie ou se supprime sur place.
* Les champs ajoutés à une catégorie s'affichent sur la fiche du ticket, où ils se corrigent directement.
* Les registres du menu Ticket s'ouvrent sur la liste de Digirisk, avec son menu de gauche.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/ticket-actions.png" alt="Onglet Actions d'un ticket : deux actions curatives, dont une terminée, deux correctives et une préventive, avec leur responsable, leur échéance et leur avancement">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/ticket-pdf-declaration.png" width="49%" alt="Fiche ticket en PDF, première page : objet, déclaration, unité de travail, lieu, déclarant, registres et message">
<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/ticket-pdf-analyse.png" width="49%" alt="Fiche ticket en PDF, deuxième page : l'analyse QQOQCCP et les actions curatives avec leur avancement">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/ticket-categorie.png" alt="Configuration d'une catégorie de tickets : les champs du formulaire avec leurs cases Visible et Requis, le crayon et la corbeille d'un champ ajouté, et à droite l'aperçu de l'interface publique avec le lien « Agrandir »">

### Accidents

* À côté de la victime et du responsable, un **« + » crée l'utilisateur** sans quitter la fiche : nom, prénom, adresse e-mail facultative. Si un nom proche existe déjà, il est proposé.
* Une recherche sans résultat propose « Créer l'utilisateur « … » », avec le formulaire déjà rempli.
* Le ticket lié s'affiche avec son objet, plus seulement sa référence.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/accident-utilisateur.png" alt="Création d'un accident : sous la victime, le formulaire « Nouvel utilisateur » ouvert par le « + », et le ticket lié affiché avec son objet">

### Plan d'actions (PAPRIPACT)

* Le tableau de bord du PAPRIPACT se compose de **widgets à déplacer et à redimensionner**. Chacun garde sa disposition, et « Enregistrer pour tous » en fait celle de toute l'entreprise.
* L'avancement global tient sur une ligne au-dessus du kanban.
* La fenêtre « Ajouter une tâche » de la liste des risques reprend la présentation de celle du risque.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/papripact-tableau-de-bord.png" alt="Tableau de bord du PAPRIPACT en cours de modification : widgets à déplacer et à redimensionner, boutons « Ajouter un widget », « Enregistrer pour tous » et « Enregistrer »">

### Configuration et aide

* Les onglets de la configuration sont regroupés en quatre : Évaluation, Suivi, Prévention et Paramètres.
* De courtes **animations** expliquent les risques hérités et partagés, l'import d'un risque dans une unité et la création d'utilisateurs : cliquez sur une vignette « lecture » ou sur « Voir en animation ».

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/configuration-onglets.png" alt="Configuration de Digirisk : les onglets Évaluation, Suivi, Prévention et Paramètres, et les pages de l'onglet Évaluation">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.13.0/aide-animee.png" width="75%" alt="Animation d'aide sur les risques hérités : le réglage « Risques hérités - Listings » encadré, et son explication en légende">

## Améliorations & corrections

### Arborescence des GP/UT

* Le panneau des groupements et unités de travail s'affiche plus vite dans les grandes arborescences : les branches repliées ne se chargent qu'à l'ouverture.
* « Tout déplier » et « Tout replier » sont retenus d'une page à l'autre, et les branches laissées ouvertes s'affichent dès le chargement.
* L'arborescence reste visible sur les onglets ajoutés par d'autres modules (diffusion, contrôles, sondages). Ajouter ou supprimer un élément garde la page affichée.
* Les boutons GP, UT et poubelle sont recentrés, et le menu réduit ne clignote plus au chargement.

### Tickets et interface publique

* Les champs ajoutés à une catégorie sont enregistrés : ce que le déclarant y saisissait était perdu. Leur ordre, leurs dates et leur mise en page sont aussi corrigés.
* Une déclaration part une seule fois, même si le déclarant appuie plusieurs fois sur Envoyer.
* La vignette d'une photo envoyée depuis l'interface publique est réparée.

### Documents

* Le lien de téléchargement du tableau de bord donne toujours le dernier document unique, et plus le dernier PDF généré, une présentation par exemple.
* La présentation du document unique au CSE s'appelle maintenant **« Présentation »**, car elle ne s'adresse pas toujours à un CSE : son modèle devient « DU-PRESENTATION-16-9 ». Vos fichiers déjà générés restent dans la liste.
* L'enquête accident et le permis de feu se génèrent quel que soit leur statut.
* Listing des risques : les champs des tâches à afficher se choisissent par des cases, comme les autres options.
* L'ajout d'un risque, les registres, les listes, l'affichage légal et la diffusion d'informations n'affichent plus d'avertissements techniques.

### Affichage légal

* La convention collective enregistrée n'est plus remplacée par une autre à l'enregistrement suivant, et une convention non choisie n'imprime plus « Intitulé : -1 ».
* Les coordonnées de l'inspection du travail et du service de santé au travail sont celles du tiers. L'adresse du contact ne sert que si le tiers n'en a pas, et le téléphone du tiers s'imprime quand le contact n'en a pas.

### Accidents, plans de prévention et permis de feu

* L'export Excel de la liste des accidents n'échoue plus quand aucun champ supplémentaire n'est filtré.
* Application mobile : le responsable de l'entreprise utilisatrice est celui de la configuration, et non plus la personne connectée. S'il n'a pas encore signé, « Faire signer maintenant » le lui propose.

### Risques, effectifs et configuration

* Archiver ou désarchiver des risques en masse affiche maintenant un message de confirmation.
* La répartition d'un groupe d'exposition ne compte plus les groupements et unités de travail mis à la corbeille.
* L'effectif transmis à DigiBoard est celui de l'entité demandée, et le compte technique de l'API n'est plus compté comme un salarié.
* Les réglages du partage des risques entre entités ne se grisent plus à tort.
* Les groupes d'utilisateurs Utilisateurs et Administrateurs de Digirisk retrouvent leur propre description.
* Les membres des groupes Lecteurs et Utilisateurs de Digirisk retrouvent les affichages légaux et les enquêtes accident. À la première activation du module, le groupe Administrateurs reçoit les permissions qu'annonce sa description : Digirisk et les modules nécessaires.
* Les pages de tags, de société et de projet ouvertes depuis Digirisk suivent son apparence, et leur menu de gauche descend jusqu'en bas.
* Le « + » des sessions RPS, des groupes d'exposition et de la bibliothèque de risques ne fait plus défiler la page.
* Des fautes sont corrigées dans la configuration des catégories de tickets et des GP/UT.

## Testez les nouveautés maintenant

**Allez tester la revue des évaluations de risques sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.12.0](https://github.com/Evarisk/Digirisk/compare/23.12.0...23.13.0) et 23.13.0

* [#6082] [Utilisateurs] fix: permissions d'un nouveau groupe « Digirisk - Administrateurs » conformes à sa description [`3fba9f8b`](https://github.com/Evarisk/Digirisk/commit/3fba9f8b)
* [#6080] [DU] rework: présentation CSE renommée « Présentation », elle ne s'adresse pas forcément à un CSE [`850bc86f`](https://github.com/Evarisk/Digirisk/commit/850bc86f)
* [#6080] [DU] feat: onglets Document unique, Présentation et Mode d'emploi dans les fichiers joints [`6f51d623`](https://github.com/Evarisk/Digirisk/commit/6f51d623)
* [#6078] [LegalDisplay] fix: avertissements PHP quand une donnée de l'affichage légal ou de la diffusion d'informations n'est pas renseignée [`59c3fd2d`](https://github.com/Evarisk/Digirisk/commit/59c3fd2d)
* [#6076] [Utilisateurs] fix: affichages légaux et enquêtes accident pour les groupes Lecteurs et Utilisateurs [`50ddcf9f`](https://github.com/Evarisk/Digirisk/commit/50ddcf9f)
* [#6074] [Aide] fix: animations Multi-société, Utilisateurs et Groupes retournées avec les libellés à jour [`276378a0`](https://github.com/Evarisk/Digirisk/commit/276378a0)
* [#6074] [Utilisateurs] fix: les groupes et leurs descriptions s'écrivent « Digirisk », plus « DigiRisk » [`49417182`](https://github.com/Evarisk/Digirisk/commit/49417182)
* [#6066] [Risques] fix: message d'« Archiver » et « Désarchiver » en masse, jamais affiché [`fe341bb0`](https://github.com/Evarisk/Digirisk/commit/fe341bb0)
* [#6068] [Utilisateurs] fix: chaque groupe Digirisk garde sa description, pas de préfixe vide sans nom de société [`b223136a`](https://github.com/Evarisk/Digirisk/commit/b223136a)
* [#6069] [Configuration] fix: avertissement API sur la page Utilisateurs, partage des risques comparé par identifiants, coquille « des des » [`dd7ebc50`](https://github.com/Evarisk/Digirisk/commit/dd7ebc50)
* [#6065] [Aide] feat: animations des risques hérités et partagés, de l'import dans une UT et de la création d'utilisateurs [`3587fc14`](https://github.com/Evarisk/Digirisk/commit/3587fc14)
* [#6063] [Risques] feat: « Toujours d'actualité » en un clic sur les risques non réévalués depuis le délai de revue [`51d8dd3f`](https://github.com/Evarisk/Digirisk/commit/51d8dd3f)
* [#6017] [Risques] feat: revue des évaluations, risques à réévaluer après une action terminée et risques non réévalués depuis un délai réglable [`30431972`](https://github.com/Evarisk/Digirisk/commit/30431972)
* [#6059] [Risques] fix: avertissements PHP au retrait des filtres et à l'ajout d'une évaluation sans date ni photo [`35fbbaba`](https://github.com/Evarisk/Digirisk/commit/35fbbaba)
* [#5997] [Ticket] feat: fiche ticket PDF refaite, avec la déclaration, l'analyse QQOQCCP, les actions, l'historique et la signature [`5dff4522`](https://github.com/Evarisk/Digirisk/commit/5dff4522)
* [#6050] [Ticket] feat: actions curatives à côté des correctives et des préventives [`d859f535`](https://github.com/Evarisk/Digirisk/commit/d859f535)
* [#6000] [Accident] feat: victime et responsable créés depuis la fiche accident, avec leur nom et leur prénom [`c2da0d12`](https://github.com/Evarisk/Digirisk/commit/c2da0d12)
* [#5933] [Document] fix: fiches GP/UT, pas de saut de ligne après « Personnes présentes » quand aucun groupe d'exposition ne suit [`02b2453e`](https://github.com/Evarisk/Digirisk/commit/02b2453e)
* [#5933] [Document] feat: répartition des groupes d'exposition dans le DU et « Personnes présentes » dans les documents [`58206c60`](https://github.com/Evarisk/Digirisk/commit/58206c60)
* [#5882] [RPS] fix: type PHPDoc de $fields de RpsScope et RpsAnswer covariant avec CommonObject (default en chaine) [`77a150d3`](https://github.com/Evarisk/Digirisk/commit/77a150d3)
* [#5883] [RPS] fix: confirmation de la consolidation en lot alignée sur la cotation de #6048 [`637e4c05`](https://github.com/Evarisk/Digirisk/commit/637e4c05)
* [#6054] [LegalDisplay] fix: la convention collective enregistrée n'est plus remplacée par une autre à l'enregistrement suivant [`f724b837`](https://github.com/Evarisk/Digirisk/commit/f724b837)
* [#5882] [RPS] feat: report d'un niveau commun des questionnaires RPS écrit par RpsAnswer et RpsScope [`b45b69b4`](https://github.com/Evarisk/Digirisk/commit/b45b69b4)
* [#3074] [LegalDisplay] fix: téléphone du tiers quand le contact du médecin ou de l'inspecteur du travail n'en a pas [`caebc591`](https://github.com/Evarisk/Digirisk/commit/caebc591)
* [#6051] [LegalDisplay] fix: convention collective non choisie imprimée « Intitulé : -1 » sur l'affichage légal [`8ff6b0fd`](https://github.com/Evarisk/Digirisk/commit/8ff6b0fd)
* [#5883] [RPS] feat: consolider les anciens risques psychosociaux de plusieurs unités en une fois, depuis le niveau 0 [`feb9a13c`](https://github.com/Evarisk/Digirisk/commit/feb9a13c)
* [#5885] [RPS] rework: ancien parcours d'ajout des RPS derrière un interrupteur de la configuration des risques [`e42641d4`](https://github.com/Evarisk/Digirisk/commit/e42641d4)
* [#5884] [RPS] fix: consolidation traduite, facteurs reconnus par les libellés traduits et non plus par des mots français [`5dd304c1`](https://github.com/Evarisk/Digirisk/commit/5dd304c1)
* [#5881] [RPS] fix: contrôles côté serveur de save_rps_assessment.php [`3137db2c`](https://github.com/Evarisk/Digirisk/commit/3137db2c)
* [#5882] [RPS] feat: classes RpsScope et RpsAnswer, historique de la qualification des unités dans leurs événements [`97c6d861`](https://github.com/Evarisk/Digirisk/commit/97c6d861)
* [#6048] [RPS] feat: cotation des RPS en moyenne par défaut, niveau le plus élevé sur option de la configuration des risques [`e0ea5e99`](https://github.com/Evarisk/Digirisk/commit/e0ea5e99)
* [#6044] [Evaluator] fix: getNbEmployees() counts the workforce of the entity asked by DigiBoard [`e2a63b84`](https://github.com/Evarisk/Digirisk/commit/e2a63b84)
* [#6043] [Documentation] fix: dol_sanitizeFileName() dans les règles de sécurité de CLAUDE.md [`81a7c0f2`](https://github.com/Evarisk/Digirisk/commit/81a7c0f2)
* [#6042] [Accident] fix: l'export Excel ne plante plus quand aucun champ supplémentaire n'est filtré [`d0b2076c`](https://github.com/Evarisk/Digirisk/commit/d0b2076c)
* [#6039] [LegalDisplay] fix: repli sur l'adresse du contact quand le tiers de l'inspection ou du service de santé n'en a pas [`4d897aca`](https://github.com/Evarisk/Digirisk/commit/4d897aca)
* [#6036] [LegalDisplay] fix: adresse de l'inspection et du service de santé au travail prise sur le tiers, plus sur le contact [`2c2cb7ab`](https://github.com/Evarisk/Digirisk/commit/2c2cb7ab)
* [#5878] [RPS] feat: rattacher une action de prévention existante au risque psychosocial d'une unité [`de6f117f`](https://github.com/Evarisk/Digirisk/commit/de6f117f)
* [#6034] [RPS] feat: suites des questionnaires RPS : import de la grille INRS, DigiQuali, lien et limite par unité, moyenne commune, méthode « Faire le point », médiane, histogramme et suppression d'une réponse [`5ccfe6ed`](https://github.com/Evarisk/Digirisk/commit/5ccfe6ed)
* [#5877] [RPS] feat: questions complémentaires de l'entité et questions des critères INRS reformulables, depuis la fenêtre des critères [`1a83d225`](https://github.com/Evarisk/Digirisk/commit/1a83d225)
* [#6032] [RiskAssessmentDocument] fix: is_array() inutile relevé par phpstan [`a841b386`](https://github.com/Evarisk/Digirisk/commit/a841b386)
* [#6032] [RiskAssessmentDocument] feat: Document Unique généré en arrière-plan par Saturne, une étape par fiche GP/UT [`be09c440`](https://github.com/Evarisk/Digirisk/commit/be09c440)
* [#5984] [Ticket] fix: ordre des champs d'une sous-catégorie, dates natives et mise en page des champs ajoutés sur l'interface publique [`e8942284`](https://github.com/Evarisk/Digirisk/commit/e8942284)
* [#6008] [Ticket] feat: champs ajoutés depuis la configuration des catégories dans la fiche ticket Digirisk [`594eb5c8`](https://github.com/Evarisk/Digirisk/commit/594eb5c8)
* [#6027] [Papripact] feat: dashboard widgets that move, resize and leave no gap, with a default layout for all [`9710ca8f`](https://github.com/Evarisk/Digirisk/commit/9710ca8f)
* [#6026] [Task] feat: task add modal of the risk list laid out as the risk edit modal [`1ded4ef1`](https://github.com/Evarisk/Digirisk/commit/1ded4ef1)
* [#6024] [PWA] fix: responsable de l'entreprise utilisatrice repris de la configuration (plan de prévention, permis de feu) [`5557914e`](https://github.com/Evarisk/Digirisk/commit/5557914e)
* [#5999] [Ticket] feat: traçabilité, étiquettes et message modifié notés avant et après [`753459ad`](https://github.com/Evarisk/Digirisk/commit/753459ad)
* [#5998] [Ticket] feat: événement de création d'une action, titre « AC - réf - libellé » et détail complet [`0972b6e5`](https://github.com/Evarisk/Digirisk/commit/0972b6e5)
* [#5990] [ListingRisks] feat: cases « Afficher » pour les champs des tâches, comme les autres options [`ea9829f2`](https://github.com/Evarisk/Digirisk/commit/ea9829f2)
* [#6001] [Accident] feat: objet du ticket à côté de sa référence dans le registre lié [`73baedcc`](https://github.com/Evarisk/Digirisk/commit/73baedcc)
* [#5956] [Documents] fix: registre sans soignant ni signature, indices null et propriétés dynamiques (PHP 8.5) [`057359f9`](https://github.com/Evarisk/Digirisk/commit/057359f9)
* [#6015] [Project] fix: Digirisk theme on the project tabs of the environmental action plan [`bf3118e3`](https://github.com/Evarisk/Digirisk/commit/bf3118e3)
* [#6015] [Company] fix: Digirisk theme on the company setup tabs, collective agreement select within the screen [`d1cd26f1`](https://github.com/Evarisk/Digirisk/commit/d1cd26f1)
* [#6015] [Menu] fix: left menu down to the bottom of the native tabs opened from the Digirisk menu [`02460567`](https://github.com/Evarisk/Digirisk/commit/02460567)
* [#6015] [Category] fix: Digirisk theme on the tag pages opened from the Digirisk menu [`53a1804a`](https://github.com/Evarisk/Digirisk/commit/53a1804a)
* [#6013] [Document] fix: generate the document at every status (accident investigation, fire permit) [`f68c17f0`](https://github.com/Evarisk/Digirisk/commit/f68c17f0)
* [#6011] [Ticket] feat: a bar between the settings and the preview of the public interface sets the width of the preview [`45ac22e2`](https://github.com/Evarisk/Digirisk/commit/45ac22e2)
* [#6011] [Ticket] feat: enlarge the preview of the public interface on the ticket category configuration [`ce4ae580`](https://github.com/Evarisk/Digirisk/commit/ce4ae580)
* [#6006] [Papripact] feat: global progress on one line, settings button at its end and no average sentence [`c9af17f5`](https://github.com/Evarisk/Digirisk/commit/c9af17f5)
* [#6003] [Ticket] fix: the fields added from the category configuration are saved by the public interface [`ef91b616`](https://github.com/Evarisk/Digirisk/commit/ef91b616)
* [#5987] [Ticket] feat: public declaration form laid out for the phone first [`56738884`](https://github.com/Evarisk/Digirisk/commit/56738884)
* [#5995] [PHP 8] fix: avertissements « Undefined array key » sur la liste des risques partagés et la configuration Sécurité [`ebabd478`](https://github.com/Evarisk/Digirisk/commit/ebabd478)
* [#5986] [Ticket] feat: pencil and trash on the ticket fields added from the category configuration [`8a37fba7`](https://github.com/Evarisk/Digirisk/commit/8a37fba7)
* [#5985] [Ticket] fix: ticket categories listed by their numeric type, as PHPStan expects [`04b998e4`](https://github.com/Evarisk/Digirisk/commit/04b998e4)
* [#5991] [Ticket] fix: thumbnail of a photo sent from the public interface [`256ee5b9`](https://github.com/Evarisk/Digirisk/commit/256ee5b9)
* [#5985] [Ticket] fix: voice notes split robust to a field order that is not a list [`06d8a1e4`](https://github.com/Evarisk/Digirisk/commit/06d8a1e4)
* [#5985] [Ticket] style: photos and voice notes buttons at the same height in their two fields [`e5883ce6`](https://github.com/Evarisk/Digirisk/commit/e5883ce6)
* [#5988] [Ticket] fix: public declaration form sent once, however many clicks its button gets [`aea8a671`](https://github.com/Evarisk/Digirisk/commit/aea8a671)
* [#5985] [Ticket] feat: photos and voice notes as two fields of the public interface [`56ddabc8`](https://github.com/Evarisk/Digirisk/commit/56ddabc8)
* [#5982] [Ticket] feat: declaration date of the public interface as one date and time field, as its preview [`589d42cc`](https://github.com/Evarisk/Digirisk/commit/589d42cc)
* [#5980] [Ticket] feat: list of the registers with the left menu [`1db33639`](https://github.com/Evarisk/Digirisk/commit/1db33639)
* [#5980] [Ticket] feat: list of the registers design from the Digirisk entries of the Ticket menu [`41715614`](https://github.com/Evarisk/Digirisk/commit/41715614)
* [#5978] [Menu] fix: reduced left menu no longer flickers while a GP/UT tree page loads [`9b437c9d`](https://github.com/Evarisk/Digirisk/commit/9b437c9d)
* [#5970] [Navigation] fix: arbre GP/UT sur les onglets que d'autres modules ajoutent au DU et aux GP/UT [`fb4ceb6b`](https://github.com/Evarisk/Digirisk/commit/fb4ceb6b)
* [#5975] [Navigation] fix: « Tout déplier / Tout replier » retenus au rechargement [`35b0acd8`](https://github.com/Evarisk/Digirisk/commit/35b0acd8)
* [#5971] [Navigation] fix: les branches laissées dépliées sont rendues avec la page, par un cookie miroir [`5bf45509`](https://github.com/Evarisk/Digirisk/commit/5bf45509)
* [#5972] [Navigation] fix: boutons GP / UT / poubelle de l'arbre recentrés [`ccac92a3`](https://github.com/Evarisk/Digirisk/commit/ccac92a3)
* [#5968] [DU] fix: dashboard download link to the last DU PDF, not the last PDF of the folder [`95a540af`](https://github.com/Evarisk/Digirisk/commit/95a540af)
* [#5968] [DU] remove: odt template of the risk assessment document, the DU PDF becomes the default model [`2cd6ec4e`](https://github.com/Evarisk/Digirisk/commit/2cd6ec4e)
* [#5965] [ExposureGroup] fix: la répartition d'un groupe ne compte plus les parts des GP/UT à la corbeille [`ca31ccb3`](https://github.com/Evarisk/Digirisk/commit/ca31ccb3)
* [#5964] [Config] fix: libellé du GP/UT doublement échappé dans l'erreur des personnes présentes [`8d709013`](https://github.com/Evarisk/Digirisk/commit/8d709013)
* [#5962] [ExposureGroup] feat: option pour bloquer à 100 % la répartition d'un groupe d'exposition [`17ae44a3`](https://github.com/Evarisk/Digirisk/commit/17ae44a3)
* [#5960] [IHM] feat: onglets de l'administration regroupés (Évaluation, Suivi, Prévention, Paramètres) [`379857b9`](https://github.com/Evarisk/Digirisk/commit/379857b9)
* [#5063] [Navigation] fix: le panneau GP/UT ne rend plus que ses branches ouvertes, les autres arrivent en AJAX [`a8e0744b`](https://github.com/Evarisk/Digirisk/commit/a8e0744b)
* [#5957] [Organisation] fix: suppression et ajout rapide du panneau de navigation gardent les paramètres de la page [`e50bbf6d`](https://github.com/Evarisk/Digirisk/commit/e50bbf6d)
* [#5953] [IHM] fix: le bouton « + » des sessions RPS, groupes d'exposition et bibliothèque de risques ne fait plus défiler la page [`ef97df41`](https://github.com/Evarisk/Digirisk/commit/ef97df41)
* [#2780] [Setup] fix: le compte technique USERAPI n'est plus compté comme salarié [`264d16ff`](https://github.com/Evarisk/Digirisk/commit/264d16ff)
* [#5951] [Traduction] fix: fautes dans les libellés français de la configuration des catégories de tickets [`aa22efbc`](https://github.com/Evarisk/Digirisk/commit/aa22efbc)
* [#5949] [Droits] fix: droits lus par $user->hasRight(), plus d'avertissement « Undefined property » pour un utilisateur en lecture seule [`0691452b`](https://github.com/Evarisk/Digirisk/commit/0691452b)
* [#5921] [Ticket] feat: libellés personnalisés de l'interface publique des tickets saisis langue par langue [`57c19d7d`](https://github.com/Evarisk/Digirisk/commit/57c19d7d)
