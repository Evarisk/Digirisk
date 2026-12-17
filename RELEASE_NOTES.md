# [Digirisk] [23.14.0] - Nouveau PDF du PAPRIPACT - Procès-verbal de carence du CSE - Tâches modifiables dans la liste des risques

Description : Le plan d'action (PAPRIPACT) a un nouveau PDF à la charte du document unique, la page Social enregistre le procès-verbal de carence du CSE, et les tâches se modifient sans quitter la liste des risques. Les groupements et unités de travail se copient, l'agenda dit ce qui a changé, la fiche ticket Digirisk fait tout ce que fait celle de Dolibarr, et le document unique détaille l'évaluation des risques psychosociaux de chaque unité.

**Cette version demande Saturne 23.18.0 ou supérieur.**

## 🎬 La nouveauté en vidéo

<a href="https://github.com/Evarisk/Digirisk/releases/download/23.14.0/digirisk-23.14.0.mp4"><img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/video_poster_digirisk_23.14.0.jpeg" alt="Digirisk 23.14.0 en vidéo (50 s) : nouveau PDF du PAPRIPACT, procès-verbal de carence du CSE, tâches modifiables dans la liste des risques"></a>

*Cliquez sur l'image pour voir la vidéo (50 s).*

## Nouvelles fonctionnalités et innovations

### Plan d'action (PAPRIPACT)

* **Un nouveau PDF du PAPRIPACT**, « PAPRIPACT-A3-SYNTHESE », à la charte du document unique : bandeau de titre, chiffres clés, répartition des actions par niveau de risque et par colonne du Kanban, tableau groupé par niveau de risque, ligne de total et pages numérotées. Il reprend les mêmes données et les mêmes filtres que le PAPRIPACT actuel, qui reste le modèle par défaut : la fiche projet génère les deux.
* La barre du plan d'action prend l'allure des onglets, et les exports sont rangés dans un menu.
* « Changer de projet » ne propose plus que le projet du document unique et les projets portant le tag « Plan d'action du DU ». Les années précédentes du plan d'action sont lues dans les anciens projets DU repérés par ce tag.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/papripact-synthese.png" alt="Page 1 du nouveau PDF PAPRIPACT-A3-SYNTHESE : bandeau de titre, chiffres clés (109 actions correctives, 21 % d'avancement moyen, 17 actions en retard, 7 995 € de budget, 3 h de charge), actions par niveau de risque et par état d'avancement, puis le tableau des actions groupé par niveau de risque">

### Procès-verbal de carence du CSE

* Quand personne ne se présente à l'élection du CSE, la section CSE de la page **Social** enregistre le procès-verbal de carence : dates d'annonce de l'élection, du second tour et du PV, dépôt du cerfa 15248 (un fichier par collège au besoin), aperçu et suppression confirmée.
* Un avertissement, sans blocage, signale un second tour ou un PV daté moins de 30 jours après l'annonce. La jauge de la page compte le PV à la place des membres.
* La **diffusion d'informations** affiche le PV daté à la place des membres quand personne n'est élu, ou en plus d'eux en cas de carence partielle. Le document en reprend la date (balises `{proces_verbal_carence}` et `{proces_verbal_carence_date}`).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/cse-carence.png" alt="Page Social, section Comité social et économique : dates de l'annonce, de l'élection et du second tour, puis le procès-verbal de carence daté du 20/11/2026 avec son cerfa 15248 joint">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/cse-diffusion.png" alt="Diffusion d'informations : sous le médecin du travail, l'inspecteur du travail et les responsables harcèlement, la ligne « Procès-verbal de carence du CSE » avec sa date et le cerfa">

### Liste des risques

* **Les tâches se modifient directement dans la liste des risques** : un clic sur une valeur de la carte d'une tâche (libellé, dates, charge prévue, budget, avancement, responsable, contributeurs) l'ouvre en saisie, sans recharger la page ni perdre les filtres.
* Chaque évaluation et chaque action dit **qui l'a modifiée et quand**, dans la liste et sur la fiche.
* Une nouvelle évaluation **repart de la cotation de la précédente** : la case de la méthode simple, ou les cinq critères de la méthode avancée, sont déjà cochés. Il ne reste qu'à changer ce qui a bougé.
* Au survol d'un risque, une fiche résume sa famille, sa dernière cotation et son groupement ou unité de travail.
* Au-dessus de la liste : « Risques sur le site : 47, Risques partagés : 3 », le second mène aux risques partagés. Le filtre des catégories de danger accepte plusieurs choix, sur les listes des risques, des risques hérités, des risques partagés et l'onglet Archives.
* La navigation entre les pages est aussi en bas des listes de risques, de signalisations, d'évaluateurs et d'utilisateurs.
* La proposition de réévaluer un risque à la clôture d'une tâche peut être coupée (lien « Ne plus proposer », réglage dans la configuration du document unique).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/taches-liste-risques.png" alt="Liste des risques : la carte d'une tâche ouverte en saisie sur son avancement, à côté de l'évaluation du risque et des autres tâches">

### Groupements et unités de travail

* **Copier un groupement ou une unité de travail** : le bouton « Cloner » de la fiche reprend le nom, le parent, les sous-éléments, les risques avec leur dernière évaluation, les signalisations et les actions, chacun à cocher.
* Dans l'arborescence, la date de dernière mise à jour s'affiche sous le libellé de chaque groupement et unité de travail.
* Déplacer un élément dans l'arborescence ne laisse plus qu'un événement, qui dit d'où il vient et où il va (au lieu d'un événement par groupement et unité réenregistrés).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/cloner-gput.png" alt="Fenêtre « Cloner » d'un groupement : libellé, élément parent, et les cases pour copier les sous-éléments, les risques et leur dernière évaluation, les signalisations et les actions">

### Agenda : ce qui a changé, avant et après

* Les événements d'une modification disent maintenant ce qui a changé : le titre nomme les champs modifiés, la description donne l'ancienne et la nouvelle valeur de chacun. Il faut Saturne 23.18.0.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/evenement-avant-apres.png" alt="Événement de l'agenda « Unité de travail UT1 modifié(e) : Libellé, Personnes présentes (vide) → 25,00 », la description donnant l'ancien et le nouveau libellé">

### Tickets

* **La fiche ticket Digirisk reprend les fonctions de la fiche Dolibarr**, sur tous ses onglets : mails (destinataires du ticket proposés, modèles avec variables remplies, envoi séparé aux collègues et aux externes, mails reçus lisibles), événement, message privé, intervention, abandon, réouverture, clonage, suppression et objets liés. Les onglets Contacts, Notes, Fichiers et Événements prennent son design.
* Les états, « Fermer le ticket » et les autres actions sont réunis dans une seule barre sous les colonnes, et la zone de saisie du message est plus grande.
* **Tout le menu Ticket prend le design de la fiche Digirisk** (accueil, création, listes, statistiques, tags, base de connaissance) quand les tickets sont parcourus avec elle. Un réglage, désactivé par défaut, l'active dès la connexion. Les onglets de DoliLetter, DigiQuali et ReedCRM sur un ticket affichent le bandeau de la fiche.
* Le titre de la page de succès d'une déclaration se règle par catégorie de ticket, et le texte à accepter pour la signature n'apparaît que quand la signature est obligatoire.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/ticket-fiche.png" alt="Fiche ticket Digirisk : les états et les actions (événement, mail, message privé, fermer le ticket, cloner, supprimer) dans une seule barre, au-dessus de la conversation">

### Risques psychosociaux (RPS)

* **Le document unique détaille l'évaluation RPS de chaque unité de travail** : les réponses rangées par facteur, avec leur niveau et leur commentaire, et les actions avec le facteur qu'elles visent (partie 6 du DU en PDF, chapitre 4 du modèle classique).
* Un nouveau modèle « Détail des RPS » se génère sur la fiche d'un groupement ou d'une unité de travail. La synthèse publique peut proposer ce PDF dans son onglet RPS, sans le nom des responsables d'action (réglage éteint par défaut).
* Nouveau réglage, éteint par défaut : **les RPS s'évaluent au niveau d'un groupement**, et ses unités de travail sans évaluation propre la reprennent, jusque dans le document unique.
* Le questionnaire public propose « Commenter ma réponse » sous chaque question. Les commentaires apparaissent sous leur critère dans l'onglet Questionnaires RPS.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/rps-detail.png" alt="PDF « Détail des RPS » d'une unité de travail : les réponses au questionnaire rangées par facteur de risque psychosocial, avec leur niveau">

### Documents

* Le modèle DU-A4-PORTRAIT se génère aussi sur la fiche d'un groupement (toute sa branche) ou d'une unité de travail, avec les actions à la charte du document unique complet.
* La période des registres santé et sécurité se choisit à la génération du document unique.
* Une fiche de groupement « Tous les risques » range en trois tableaux les risques propres, hérités et partagés.
* Le rapport d'évolution liste les risques, signalisations, évaluateurs et accidents supprimés pendant la période.
* L'affichage légal a une page « Lutte contre les discriminations » (article L. 1142-6 du Code du travail, articles 225-1 à 225-4 du Code pénal, à jour du 26/08/2026).
* Nouveau modèle PDF « Enquête Accident V2 », avec le schéma ITAMAMI, à côté de l'actuel.

### Plans de prévention et permis de feu

* La fiche d'un plan de prévention liste ses permis de feu, avec un bouton qui en crée un, le plan déjà choisi.
* Dans les participants, les lignes « Responsable de l'entreprise extérieure » et « Intervenants extérieurs » proposent d'office l'entreprise extérieure de la fiche et ses contacts.
* Le permis de feu n'a plus d'horaires : la période se donne à l'heure près, dans une durée maximale réglable (24 h par défaut, un mois au plus).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.14.0/plan-prevention-permis.png" alt="Fiche d'un plan de prévention : « Liste des permis de feu (3) », avec leur référence, leur libellé, leurs dates et leur état, et le bouton + qui en crée un">

### Et aussi

* Un accident créé depuis un registre reprend le sujet, la description, le GP/UT et la date du ticket, et laisse choisir la victime et le responsable.
* Le tableau de bord montre le dernier risque ajouté pour chaque niveau de cotation, et la liste des tâches la cotation du risque lié, en colonne et en filtre.
* Le formulaire de création des utilisateurs passe au-dessus de la liste (« Création rapide d'utilisateurs »), et la liste des évaluateurs affiche la fonction de chacun, qui se cherche aussi.

## Améliorations & corrections

### Risques et évaluations

* Les bornes de la cotation simple suivent l'échelle (51-79, 80-100) : une cotation de 79 ou de 80 n'est plus rangée au mauvais niveau.
* Un risque faible coté « 0-47 » ne s'imprime plus « 0 » dans les documents.
* Une évaluation sans cotation n'est plus comptée en « Risque faible » au tableau de bord.
* Le filtre de la liste des risques n'est plus ignoré après un tri ou depuis une tuile du tableau de bord.
* La liste des risques défile dans son cadre, sa référence est plus discrète et les protections tiennent sur une ligne.
* L'import depuis Digirisk WordPress reprend la catégorie « trébuchement, heurt ou autre perturbation du mouvement ».

### Documents

* Plus de « N/A » dans les cellules vides de la liste des risques ni dans la description d'une fiche GP/UT.
* Le pictogramme « Actions en cours » s'affiche dans les PDF produits sur un serveur Linux.
* Le rapport d'évolution inclut le dernier jour de la période.
* Dans les PDF, les en-têtes longs des tableaux se replient au lieu de se chevaucher.
* Les consignes de sécurité par défaut des plans de prévention et permis de feu sont propres, et un texte saisi garde ses puces et ses sauts de ligne.
* Permis de feu : SIRET et code postal de l'entreprise extérieure imprimés, « Absent » pour un maître d'œuvre ou un responsable absent, heures du PDF dans le fuseau de la fiche.

### Tickets

* Un lien vers la fiche Dolibarr d'un ticket ramène à la fiche Digirisk quand elle est utilisée, et la fiche ne déborde plus sur un téléphone.
* Un formulaire de création refusé garde le GP/UT choisi, sans erreur.
* Les QR codes de l'interface publique encodent l'adresse choisie (d'origine, raccourcie ou externe) et l'affichent dessous.
* La boîte de documents de la fiche s'intitule « Digirisk » et ses modèles « Fiche du registre ».

### Plans de prévention, accidents et RPS

* Un signataire choisi comme destinataire du mail d'un plan de prévention ou d'un permis de feu le reçoit bien, et un envoi en échec garde les signataires choisis.
* Accidents : modifier un arrêt de travail ou une lésion fonctionne de nouveau sous Dolibarr 24, et un chemin réseau de déclaration d'arrêt de travail s'affiche avec un bouton de copie au lieu d'un lien mort.
* Sur DoliDroid, les boutons Valider, Réouvrir, Verrouiller, Archiver et Cloner des accidents, enquêtes, permis de feu et plans de prévention ouvrent leur confirmation.
* RPS : les questionnaires ne proposent que les unités de travail concernées ; la synthèse publique n'affiche « NC » que pour une unité non concernée et donne la moyenne RPS de l'entreprise en tête de son onglet RPS.
* RPS : confirmation avant de consolider les anciens risques d'une unité, sens contrainte ou ressource réglable sur un critère de l'INRS reformulé.
* Page Social : la date d'élection n'est plus enregistrée jour et mois inversés quand Dolibarr n'est pas en français.

### Plan d'action

* Le Kanban du plan d'action s'ouvre sans erreur de mémoire quand la base compte beaucoup de contacts.
* Kanban : retirer un contact externe d'une action ne retire plus l'utilisateur qui porte le même numéro.

### Divers

* Les animations de tutoriel ne sont plus livrées dans le module : les tutoriels restent sur le wiki et sur YouTube.
* Liste des évaluateurs et des utilisateurs : pagination juste, recherche globale sans erreur, filtres gardés en changeant de page.
* Étiquettes des accidents, plans, permis et risques : fiche de l'étiquette et filtre de la liste des risques réparés.
* Messages PHP 8 et avertissements PHP retirés (création d'un risque, formulaire d'envoi d'un plan de prévention, ODT du permis de feu).

## Testez les nouveautés maintenant

**Allez modifier une tâche depuis la liste des risques sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.13.0](https://github.com/Evarisk/Digirisk/compare/23.13.0...23.14.0) et 23.14.0

* [#6168] [RiskOverview] fix: NC seulement pour une unité non concernée, moyenne RPS de l'entreprise en tête de l'onglet [`8a98b187`](https://github.com/Evarisk/Digirisk/commit/8a98b187)
* [#6218] [Document] fix: les en-têtes longs des tableaux PDF se replient au lieu de se chevaucher [`fda46e9c`](https://github.com/Evarisk/Digirisk/commit/fda46e9c)
* [#6166] [RPS] fix: questionnaires RPS, seules les unités de travail concernées sont proposées [`211d722d`](https://github.com/Evarisk/Digirisk/commit/211d722d)
* [#6213] [ActionPlan] fix: Kanban, le retrait d'un contact externe ne retire plus l'utilisateur de même numéro ; pastille et étiquette ajoutées échappées [`59bec34d`](https://github.com/Evarisk/Digirisk/commit/59bec34d)
* [#6196] [ActionPlan] fix: Kanban du plan d'action sans erreur de mémoire quand la base a beaucoup de contacts [`6ea97acd`](https://github.com/Evarisk/Digirisk/commit/6ea97acd)
* [#6207] [Papripact] feat: nouveau PDF du PAPRIPACT à la charte du DU, proposé à côté de l'actuel [`b35d39b9`](https://github.com/Evarisk/Digirisk/commit/b35d39b9)
* [#6209] [Aide] rework: animations tutos retirées du module [`383149db`](https://github.com/Evarisk/Digirisk/commit/383149db)
* [#6204] [Document] feat: DU-A4-PORTRAIT sur les fiches de groupement et d'unité de travail, actions à la charte du DU complet [`4848055a`](https://github.com/Evarisk/Digirisk/commit/4848055a)
* [#6202] [Papripact] rework: barre du plan d'action comme les onglets, exports dans un menu [`29fe9d4b`](https://github.com/Evarisk/Digirisk/commit/29fe9d4b)
* [#2842] [Social] feat: procès-verbal de carence du CSE [`529ba876`](https://github.com/Evarisk/Digirisk/commit/529ba876)
* [#2842] [Social] fix: date d'élection enregistrée jour et mois inversés hors format français [`5e53acd3`](https://github.com/Evarisk/Digirisk/commit/5e53acd3)
* [#6200] [RPS] fix: sens contrainte ou ressource réglable quand on reformule un critère de l'INRS [`28a57ef8`](https://github.com/Evarisk/Digirisk/commit/28a57ef8)
* [#6198] [Papripact] feat: « Changer de projet » limité au projet DU et aux projets tagués « Plan d'action du DU » [`3fa39eff`](https://github.com/Evarisk/Digirisk/commit/3fa39eff)
* [#4235] [Agenda] feat: les événements disent ce qui a changé, avant et après [`dd747dd8`](https://github.com/Evarisk/Digirisk/commit/dd747dd8)
* [#4327] [Risk] feat: afficher qui a modifié une évaluation ou une action, et quand [`1eaa0d95`](https://github.com/Evarisk/Digirisk/commit/1eaa0d95)
* [#6165] [Classes] fix: propriétés non déclarées et objets comparés à un nombre (messages PHP 8) [`9397b6df`](https://github.com/Evarisk/Digirisk/commit/9397b6df)
* [#6162] [Dashboard] fix: une évaluation sans cotation n'est plus comptée en « Risque faible » [`0a1adea2`](https://github.com/Evarisk/Digirisk/commit/0a1adea2)
* [#4583] [DigiriskElement] feat: copier un groupement ou une unité de travail [`050afb24`](https://github.com/Evarisk/Digirisk/commit/050afb24)
* [#4329] [Dashboard] feat: dernier risque ajouté par niveau de cotation [`5c1d0a9a`](https://github.com/Evarisk/Digirisk/commit/5c1d0a9a)
* [#6186] [Ticket] fix: états, « Fermer le ticket » et autres actions dans une seule barre, zone de message agrandie, variables Digirisk remplies dans les modèles de la fiche [`dc629fd7`](https://github.com/Evarisk/Digirisk/commit/dc629fd7)
* [#6171] [CI] chore: rebuild compiled assets [`a74112e2`](https://github.com/Evarisk/Digirisk/commit/a74112e2)
* [#6171] [Risk] feat: modifier les tâches directement dans la liste des risques [`040e489e`](https://github.com/Evarisk/Digirisk/commit/040e489e)
* [#6184] [Ticket] fix: fiche du ticket sans débordement sur téléphone [`b81d8afa`](https://github.com/Evarisk/Digirisk/commit/b81d8afa)
* [#6184] [Ticket] feat: design de la fiche Digirisk sur tout le menu Ticket [`d4b6060d`](https://github.com/Evarisk/Digirisk/commit/d4b6060d)
* [#6169] [Papripact] fix: charger la bibliothèque Saturne pour générer le PAPRIPACT depuis la fiche projet [`e826edda`](https://github.com/Evarisk/Digirisk/commit/e826edda)
* [#6179] [Ticket] feat: bandeau de la fiche Digirisk sur les onglets des autres modules [`eb98458b`](https://github.com/Evarisk/Digirisk/commit/eb98458b)
* [#6180] [Risk] fix: réf. plus discrète et protections sur une ligne dans la liste des risques [`54950ebc`](https://github.com/Evarisk/Digirisk/commit/54950ebc)
* [#6177] [CI] add: contrôle du jeton CSRF dans l'intégration continue [`33139fff`](https://github.com/Evarisk/Digirisk/commit/33139fff)
* [#6173] [Ticket] fix: un lien vers la fiche Dolibarr ramène à la fiche Digirisk quand elle est utilisée [`80b5bb07`](https://github.com/Evarisk/Digirisk/commit/80b5bb07)
* [#6173] [Ticket] feat: la fiche ticket Digirisk reprend les fonctions de la fiche Dolibarr, sur tous ses onglets [`6487b3da`](https://github.com/Evarisk/Digirisk/commit/6487b3da)
* [#6174] [Docs] docs: règle du jeton CSRF dans CLAUDE.md [`df5bcae8`](https://github.com/Evarisk/Digirisk/commit/df5bcae8)
* [#6167] [RPS] fix: une famille de facteurs ne reste plus seule en bas de page dans le détail des RPS [`c64f6682`](https://github.com/Evarisk/Digirisk/commit/c64f6682)
* [#6167] [RPS] feat: détail des RPS par unité de travail, en PDF et sur la synthèse publique [`31bc3900`](https://github.com/Evarisk/Digirisk/commit/31bc3900)
* [#6167] [RPS] feat: détail de l'évaluation RPS de chaque unité de travail dans le document unique [`b1bc6863`](https://github.com/Evarisk/Digirisk/commit/b1bc6863)
* [#6163] [Accident] fix: modifier un arrêt de travail ou une lésion, importer des signalisations partagées (jeton absent) [`6382690d`](https://github.com/Evarisk/Digirisk/commit/6382690d)
* [#6160] [Evaluator] fix: liste des évaluateurs, nombre de pages juste au-delà de la 2e page et recherche globale sans erreur SQL [`d5286671`](https://github.com/Evarisk/Digirisk/commit/d5286671)
* [#6147] [User] fix: liste des utilisateurs, limite et filtres gardés en changeant de page ou de tri [`9e5a82b1`](https://github.com/Evarisk/Digirisk/commit/9e5a82b1)
* [#4181] [List] feat: pagination aussi en bas des listes de risques, signalisations, évaluateurs et utilisateurs [`d7052aef`](https://github.com/Evarisk/Digirisk/commit/d7052aef)
* [#2817] [RiskAssessmentDocument] feat: période des registres santé sécurité au choix à la génération du DU [`fb003606`](https://github.com/Evarisk/Digirisk/commit/fb003606)
* [#1860] [DigiriskElement] feat: date de dernière mise à jour sous le libellé des GP/UT dans l'arbre [`c6d924ec`](https://github.com/Evarisk/Digirisk/commit/c6d924ec)
* [#6146] [RPS] feat: cotation des RPS au niveau d'un groupement, reprise par ses unités de travail [`e50a6552`](https://github.com/Evarisk/Digirisk/commit/e50a6552)
* [#6152] [Card] fix: DoliDroid, Valider, Réouvrir, Verrouiller, Archiver et Cloner ouvrent leur confirmation [`96b5889c`](https://github.com/Evarisk/Digirisk/commit/96b5889c)
* [#4557] [FirePermit] fix: horaires de l'ODT sans avertissement quand un jour n'a pas d'après-midi [`bd299742`](https://github.com/Evarisk/Digirisk/commit/bd299742)
* [#4557] [FirePermit] fix: heures du PDF dans le fuseau de la fiche [`5560bc32`](https://github.com/Evarisk/Digirisk/commit/5560bc32)
* [#4557] [FirePermit] feat: plus d'horaires sur le permis de feu, durée maximale réglable (24 h par défaut) [`b4a32d26`](https://github.com/Evarisk/Digirisk/commit/b4a32d26)
* [#4599] [GroupmentDocument] feat: fiche de groupement « Tous les risques » en trois tableaux (propres, hérités, partagés) [`a5c20a30`](https://github.com/Evarisk/Digirisk/commit/a5c20a30)
* [#6145] [Document] fix: plus de « N/A » dans la case Description d'une fiche GP/UT sans description [`78098095`](https://github.com/Evarisk/Digirisk/commit/78098095)
* [#6139] [Document] fix: plus de « N/A » dans les cellules vides de la liste des risques [`300868b8`](https://github.com/Evarisk/Digirisk/commit/300868b8)
* [#3297] [LegalDisplay] feat: page « Lutte contre les discriminations » sur l'affichage légal [`cf70da6d`](https://github.com/Evarisk/Digirisk/commit/cf70da6d)
* [#4284] [Accident] fix: PHPStan, identifiant du ticket passé en entier à Ticket::fetch() [`3a7c2baa`](https://github.com/Evarisk/Digirisk/commit/3a7c2baa)
* [#4221] [Risk] feat: fiche au survol d'un risque (famille, cotation, GP/UT) [`9c2ad365`](https://github.com/Evarisk/Digirisk/commit/9c2ad365)
* [#6110] [Risk] feat: réglage pour ne plus proposer de réévaluation à la clôture d'une tâche [`41ae1600`](https://github.com/Evarisk/Digirisk/commit/41ae1600)
* [#4284] [Accident] feat: accident créé depuis un registre, repris du ticket, victime et responsable à choisir [`9c54a14b`](https://github.com/Evarisk/Digirisk/commit/9c54a14b)
* [#4460] [Ticket] fix: QR codes de l'interface publique sur l'adresse choisie, aperçu du QR code multi-entité [`7145f637`](https://github.com/Evarisk/Digirisk/commit/7145f637)
* [#6134] [AuditReport] fix: le jour de fin de la période est inclus dans le rapport d'évolution [`6e7e0c26`](https://github.com/Evarisk/Digirisk/commit/6e7e0c26)
* [#4596] [Ticket] fix: libellé du titre de la page de succès raccourci [`0078dcbf`](https://github.com/Evarisk/Digirisk/commit/0078dcbf)
* [#4596] [Ticket] feat: titre de la page de succès du ticket configurable par catégorie [`5527a405`](https://github.com/Evarisk/Digirisk/commit/5527a405)
* [#4057] [AuditReport] feat: suppressions de la période dans le rapport d'évolution [`437af3b0`](https://github.com/Evarisk/Digirisk/commit/437af3b0)
* [#6130] [PreventionPlan] fix: avertissements PHP à l'ouverture du formulaire d'envoi [`0096c3cd`](https://github.com/Evarisk/Digirisk/commit/0096c3cd)
* [#6128] [PreventionPlan] fix: envoi en échec, le formulaire garde les signataires choisis [`fb3ed96a`](https://github.com/Evarisk/Digirisk/commit/fb3ed96a)
* [#6128] [PreventionPlan] fix: un signataire choisi comme destinataire du mail le reçoit [`994f69cf`](https://github.com/Evarisk/Digirisk/commit/994f69cf)
* [#4334] [PreventionPlan] fix: objet vérifié par instanceof CommonObject, sans ?? sur element (PHPStan) [`11ca039f`](https://github.com/Evarisk/Digirisk/commit/11ca039f)
* [#6122] [Risk] fix: warnings PHP « photo » et « date » à la création d'un risque [`43ebd823`](https://github.com/Evarisk/Digirisk/commit/43ebd823)
* [#4545] [Ticket] fix: boîte de documents titrée Digirisk, modèles « Fiche du registre » [`b060b61f`](https://github.com/Evarisk/Digirisk/commit/b060b61f)
* [#4555] [Utilisateurs] feat: création rapide d'utilisateurs au-dessus de la liste [`e4cb859a`](https://github.com/Evarisk/Digirisk/commit/e4cb859a)
* [#4334] [PreventionPlan] feat: entreprise extérieure proposée pour ses participants [`23d767ec`](https://github.com/Evarisk/Digirisk/commit/23d767ec)
* [#3628] [Risk] feat: une nouvelle évaluation repart de la cotation de la précédente [`1f340173`](https://github.com/Evarisk/Digirisk/commit/1f340173)
* [#4064] [Risk] fix: Risk::countSharedRisks() vérifie la ligne lue avant d'en prendre le nombre (PHPStan) [`cc35eb77`](https://github.com/Evarisk/Digirisk/commit/cc35eb77)
* [#4064] [Risk] feat: nombre de risques du site et de risques partagés au-dessus de la liste des risques [`026efca7`](https://github.com/Evarisk/Digirisk/commit/026efca7)
* [#4289] [Accident] fix: chemin local de la déclaration d'arrêt de travail à copier au lieu d'un lien mort [`89f1696e`](https://github.com/Evarisk/Digirisk/commit/89f1696e)
* [#3816] [ODT] fix: le pictogramme « Actions en cours » s'affiche dans les PDF produits sur serveur [`4ecd7f5a`](https://github.com/Evarisk/Digirisk/commit/4ecd7f5a)
* [#6117] [Papripact] feat: années précédentes lues dans les anciens projets DU, repérés par le tag « Plan d'action du DU » [`735738bd`](https://github.com/Evarisk/Digirisk/commit/735738bd)
* [#6115] [Risk] fix: WordPress import maps the "trébuchement, heurt…" category and no longer warns on nameDigiriskWordPress [`78d3e012`](https://github.com/Evarisk/Digirisk/commit/78d3e012)
* [#6111] [FirePermit] fix: ODT du permis de feu sans avertissement PHP, avec le SIRET, le code postal et la mention « Absent » [`e869ea9d`](https://github.com/Evarisk/Digirisk/commit/e869ea9d)
* [#6112] [Ticket] fix: création refusée, le formulaire réaffiché garde le GP/UT et ne lance plus d'erreur SQL [`02c1fe56`](https://github.com/Evarisk/Digirisk/commit/02c1fe56)
* [#4523] [Evaluator] feat: fonction des utilisateurs dans la liste des évaluateurs [`797a74d3`](https://github.com/Evarisk/Digirisk/commit/797a74d3)
* [#3683] [Document] fix: consignes de sécurité par défaut et leur rendu dans les plans de prévention et permis de feu [`d83e63ee`](https://github.com/Evarisk/Digirisk/commit/d83e63ee)
* [#4510] [Ticket] feat: texte à accepter pour la signature affiché seulement quand la signature est obligatoire [`2f8ccbb7`](https://github.com/Evarisk/Digirisk/commit/2f8ccbb7)
* [#3942] [PreventionPlan] feat: permis de feu associés sur la fiche du plan de prévention [`0bb7af32`](https://github.com/Evarisk/Digirisk/commit/0bb7af32)
* [#4313] [Organization] feat: un seul événement d'agenda par glisser-déposer, qui dit d'où vient l'élément et où il va [`a9530c31`](https://github.com/Evarisk/Digirisk/commit/a9530c31)
* [#4015] [Category] fix: étiquettes des accidents, plans, permis et risques (fiche de l'étiquette, filtre de la liste des risques) [`dd0d8e60`](https://github.com/Evarisk/Digirisk/commit/dd0d8e60)
* [#4512] [Core] fix: valeur de retour de doActions, illisible pour PHPStan [`314d8101`](https://github.com/Evarisk/Digirisk/commit/314d8101)
* [#4512] [Core] fix: type des paramètres de doActions et printFieldListSearchParam, déclaré à tort « Hook » [`b89acccd`](https://github.com/Evarisk/Digirisk/commit/b89acccd)
* [#3928] [Risk] feat: filtre à choix multiple sur les catégories de danger des listes de risques [`6b4a972f`](https://github.com/Evarisk/Digirisk/commit/6b4a972f)
* [#6097] [Risk] fix: filtre ignoré après un tri ou depuis une tuile du tableau de bord [`d78cc787`](https://github.com/Evarisk/Digirisk/commit/d78cc787)
* [#4512] [Task] feat: cotation du risque dans la liste des tâches, en colonne et en filtre [`8f8ca496`](https://github.com/Evarisk/Digirisk/commit/8f8ca496)
* [#6085] [IHM] fix: retouches d'affichage (liste des risques, bandeau de réévaluation, déclaration publique, champs de tickets) [`89e18619`](https://github.com/Evarisk/Digirisk/commit/89e18619)
* [#6095] [Risk] fix: bornes de la cotation simple alignées sur l'échelle (51-79, 80-100) [`6e04230f`](https://github.com/Evarisk/Digirisk/commit/6e04230f)
* [#6084] [RPS] fix: confirmation avant de consolider les anciens risques psychosociaux d'une unité [`7b568d0f`](https://github.com/Evarisk/Digirisk/commit/7b568d0f)
* [#4177] [Document] fix: type de Risk::$riskAssessmentMethod déclaré pour PHPStan [`a50b5134`](https://github.com/Evarisk/Digirisk/commit/a50b5134)
* [#4177] [Document] fix: la cotation simple « 0-47 » ne s'imprime plus 0 dans les documents [`f7e425a4`](https://github.com/Evarisk/Digirisk/commit/f7e425a4)
* [#6091] [AccidentInvestigation] feat: modèle PDF « Enquête Accident V2 », avec le schéma ITAMAMI, à côté de l'actuel [`de8291df`](https://github.com/Evarisk/Digirisk/commit/de8291df)
* [#6088] [RPS] feat: commentaire facultatif sous chaque question du questionnaire public [`5e1aa572`](https://github.com/Evarisk/Digirisk/commit/5e1aa572)
