# [Digirisk] [23.11.0] - Document unique en PDF natif - Questionnaires RPS remplis par les salariés

Description : le Document unique complet se génère en PDF natif, avec une fenêtre qui suit la génération pas à pas. Les salariés répondent eux-mêmes, de façon anonyme, au questionnaire RPS de leur unité de travail. L'interface publique des tickets parle la langue du navigateur, et la grille de la bibliothèque des risques s'exporte en Excel.

**Cette version demande Saturne 23.10.1 ou supérieur.**

**À installer avant Saturne 23.11.0, ou en même temps.** Avec une version antérieure de Digirisk, Saturne 23.11.0 refuserait la conversion en PDF sur la fiche ticket.

## 🎬 La nouveauté en vidéo

<a href="https://github.com/Evarisk/Digirisk/releases/download/23.11.0/digirisk-23.11.0.mp4"><img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/video_poster_23.11.0.jpeg" alt="Le Document unique en PDF natif et les questionnaires RPS en vidéo (38 s)"></a>

*Cliquez sur l'image pour voir la vidéo (38 s).*

## Nouvelles fonctionnalités et innovations

### Document unique

* Nouveau modèle **DU PDF** dans l'onglet Document unique : le Document unique complet en PDF natif, avec les chapitres et les tableaux du modèle ODT, à côté de la synthèse DU-A4-PORTRAIT. Il reprend les mêmes données et les mêmes réglages que l'ODT.
* La fiche du Document unique présente ses textes comme le PDF, et les plans de site se gèrent dans le bloc média.
* Le bouton « Générer » ouvre une fenêtre de progression. Avec l'archive ZIP, la fiche de chaque groupement et unité de travail est générée l'une après l'autre, chacune avec son état (en attente, en cours, générée, en erreur) et le lien vers son fichier. La génération est plus rapide et plus légère.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/du-pdf.png" width="70%" alt="Couverture du DU PDF : titre, entreprise, période de la démarche, émetteur, destinataires avec leurs numéros, et chiffres clés (risques évalués, groupements, unités de travail, actions au plan, part du plan d'actions réalisée)">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/du-progress.png" width="60%" alt="Fenêtre de progression de la génération du Document unique : les fiches des groupements et unités de travail une à une, chacune avec son état et le lien vers son fichier, puis le Document unique et son archive ZIP">

### Risques psychosociaux

* **Questionnaires RPS publics** : les salariés répondent eux-mêmes, de façon anonyme, à la grille RPS-DU de l'INRS (ED 6403), par un lien public ou un QR code, pour leur unité de travail.
* Les sessions se créent dans le nouvel onglet « Questionnaires RPS » de la fiche de la société : un libellé, une catégorie de poste (ou toutes), les unités de travail concernées et le nombre de réponses accepté par unité.
* Le Document unique reprend la moyenne des réponses par unité de travail et la méthode suivie.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/rps-sessions.png" alt="Onglet Questionnaires RPS : une session ouverte avec son lien et son QR code à transmettre aux salariés, puis les réponses et la moyenne par unité de travail, facteur par facteur">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/rps-public.png" width="60%" alt="Questionnaire public sur les risques psychosociaux : le salarié choisit son unité de travail et sa catégorie de poste, puis répond aux 26 questions, de « Jamais » à « Toujours »">

### Bibliothèque des risques

* Bouton **Export Excel** sur l'onglet Bibliothèque des risques : un classeur avec un sommaire (chiffres clés et légende des couleurs) et la grille d'affectation aux groupements et unités de travail, dans l'ordre de l'arborescence.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/risklibrary-xlsx.png" alt="Onglet Affectation aux GP UT du classeur exporté : une ligne par groupement et unité de travail, une colonne par risque de la bibliothèque, avec la cotation, « NC » et son motif ou « ? »">

### Tickets

* L'interface publique des tickets s'affiche dans la langue du navigateur, catégories traduites comprises.
* En multi-société, un nouveau réglage dans Configuration → Tickets masque la liste des entités sur l'interface publique : un déclarant ne voit plus les autres clients de l'instance.
* Bouton **Fermer le ticket** sur la fiche ticket Digirisk (celle que le Kanban ouvre), avec une confirmation et le choix des contacts à notifier, comme sur la fiche ticket de Dolibarr.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/ticket-close.png" width="60%" alt="Fiche ticket Digirisk : le bouton Fermer le ticket sous les boutons de statut">

### Accidents

* La fiche d'un accident a un bloc **Objets liés** : son ticket et toutes les enquêtes ouvertes sur lui, chacun avec son lien et son statut.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/accident-linked.png" width="50%" alt="Bloc Objets liés de la fiche accident : le ticket d'origine et les enquêtes, chacun avec sa référence et son état">

### Plan d'actions

* La fenêtre « Ajouter une tâche au risque » propose une **durée prévue**, en heures, à côté du responsable : plus besoin d'ouvrir la fiche de la tâche pour la saisir. Le libellé y est marqué obligatoire.

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/risk-task-add.png" width="60%" alt="Fenêtre Ajouter une tâche au risque : libellé obligatoire, dates, budget, durée prévue au sablier et responsable">

### Documents

* Le tableau des registres santé-sécurité (tickets) du Document unique indique le **responsable** de chaque ticket, en ODT comme en PDF.
* Dans le document d'un plan de prévention, l'**analyse des risques** passe en tête, juste après les entreprises : le document se lit de 1 (Analyse) à 9 (Signatures).

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/du-registres.png" alt="Tableau des registres santé-sécurité du DU PDF : numéro, lieu, date, sujet, message initial, responsable, avancement et état de chaque ticket">

<img src="https://raw.githubusercontent.com/nicolas-eoxia/digiriskdolibarr/refs/heads/assets/release-23.11.0/pp-analyse.png" width="60%" alt="Première page du plan de prévention PDF : les entreprises, puis l'analyse des risques avec le détail de chaque risque et ses protections">

## Améliorations & corrections

### Document unique

* L'archive ZIP du Document unique accepte les noms de groupements et d'unités de travail qui contiennent « / », aussi sur un serveur Windows.
* Le guide utilisateur et la présentation au CSE ne reconstruisent plus toute l'archive.
* La conversion en PDF d'un document depuis une fiche demande le droit de générer ce document, comme le bouton « Générer ».

### Risques psychosociaux

* Les réponses de la grille RPS ne se perdent plus quand la liste des risques se recharge.

### Accidents

* Les documents d'une enquête accident sans tâche (brouillon) se génèrent sans erreur, et n'y reprennent plus le budget de toute l'instance.
* L'arbre des causes figure dans l'ODT de l'enquête même quand sa vignette moyenne manque.

### Tickets

* La fiche action ferme et abandonne un ticket comme la fiche de Dolibarr : date de clôture, avancement à 100 %, événement et notifications de clôture.
* Configuration d'une catégorie de ticket : un modèle d'e-mail sans destinataire, ou l'inverse, est refusé avec un message (il n'envoyait rien). L'aide du message de succès liste à nouveau les substitutions.
* La page publique sans entité a un titre et un sous-titre par défaut.
* Configuration → Tickets : les adresses e-mail à notifier se saisissent une par ligne, et une adresse invalide est refusée avec un message.
* La génération du QR code de l'interface publique demande le droit d'écriture, comme les autres actions de la page.
* Le QR code des fiches de groupement et d'unité de travail n'est dessiné qu'une fois par adresse.

### Risques, listes et navigation

* Filtres de référence, d'élément et d'entité fiabilisés dans les listes de risques et de signalisations.
* Les noms des groupements et unités de travail ne sont plus coupés au milieu d'un mot dans l'arborescence.
* Un double toucher sur « Créer » (tablette) ne crée plus deux fois le même groupement ou la même unité de travail.
* L'onglet des modèles de la bibliothèque des risques affiche la famille de risque en titre de colonne.

### Utilisateurs et effectifs

* La liste des utilisateurs Digirisk affiche une ligne par utilisateur, avec les groupes de l'entité.
* En multi-société, l'effectif calculé ne compte plus les super-administrateurs ni les comptes techniques de l'entité 0.

## Testez les nouveautés maintenant

**Allez tester le Document unique en PDF et les questionnaires RPS sur la démo : [https://demodoli.digirisk.com/](https://demodoli.digirisk.com/)**

## Comparaison des versions [23.10.0](https://github.com/Evarisk/Digirisk/compare/23.10.0...23.11.0) et 23.11.0

* [#4437] [Accident] add: objects linked to the accident on its card [`31ec2eee`](https://github.com/Evarisk/Digirisk/commit/31ec2eee)
* [#4616] [PreventionPlan] add: the risk analysis is a section of its own in the ODT template [`25165e8a`](https://github.com/Evarisk/Digirisk/commit/25165e8a)
* [#4616] [PreventionPlan] add: the risk analysis first in the prevention plan document [`1e40a2cb`](https://github.com/Evarisk/Digirisk/commit/1e40a2cb)
* [#2626] [DigiriskElement] fix: a double tap on Create no longer creates the GP/UT twice [`037ca17b`](https://github.com/Evarisk/Digirisk/commit/037ca17b)
* [#3018] [Task] add: planned workload in the add task modal of a risk, label marked as mandatory [`588b76a8`](https://github.com/Evarisk/Digirisk/commit/588b76a8)
* [#3013] [Ticket] fix: email addresses to notify entered in a text area, one per line [`0389e9f3`](https://github.com/Evarisk/Digirisk/commit/0389e9f3)
* [#3998] [Document] add: the ticket reference keeps its width in the portrait PDF [`37db0b0f`](https://github.com/Evarisk/Digirisk/commit/37db0b0f)
* [#3998] [Document] add: responsible of each ticket in the registers table of the risk assessment document [`dbd57807`](https://github.com/Evarisk/Digirisk/commit/dbd57807)
* [#3003] [Evaluator] fix: workforce computed without the users of entity 0 in multicompany [`018d7e2a`](https://github.com/Evarisk/Digirisk/commit/018d7e2a)
* [Ticket] fix: dossier et adresse du QR code de l'interface publique calculés côté serveur [`67b5fe22`](https://github.com/Evarisk/Digirisk/commit/67b5fe22)
* [#4489] [Ticket] fix: titre et sous-titre par défaut de la page sans entité de l'interface publique [`4c6230ca`](https://github.com/Evarisk/Digirisk/commit/4c6230ca)
* [#4489] [Ticket] add: masquer les entités sur l'interface publique des tickets en multi-société [`f53e9f21`](https://github.com/Evarisk/Digirisk/commit/f53e9f21)
* [Risques] fix: filtres référence, élément et entité des listes de risques et de signalisation [`4b5ff704`](https://github.com/Evarisk/Digirisk/commit/4b5ff704)
* [#4595] [Ticket] fix: configuration d'une catégorie de ticket : modèle d'e-mail et destinataires ensemble, aide des substitutions du message de succès [`87f91302`](https://github.com/Evarisk/Digirisk/commit/87f91302)
* [#4433] [Users] fix: liste des utilisateurs Digirisk, une ligne par utilisateur et les groupes de l'entité [`08493fb0`](https://github.com/Evarisk/Digirisk/commit/08493fb0)
* [#5894] [Document] fix: documents de l'enquête accident sans tâche (brouillon) : plus de fatale ODT ni de budget de toute l'instance [`899583cf`](https://github.com/Evarisk/Digirisk/commit/899583cf)
* [#4436] [Document] fix: arbre des causes repris dans l'ODT de l'enquête accident même sans sa vignette moyenne [`ae9197ef`](https://github.com/Evarisk/Digirisk/commit/ae9197ef)
* [#2577] [Ticket] feat: public ticket interface in the browser language [`59b3133e`](https://github.com/Evarisk/Digirisk/commit/59b3133e)
* [#5890] [Ticket] fix: la fiche action ferme et abandonne un ticket par Ticket::close() [`3af2f65b`](https://github.com/Evarisk/Digirisk/commit/3af2f65b)
* [#5788] [Ticket] add: bouton « Fermer le ticket » sur la fiche ticket Digirisk [`9be0d518`](https://github.com/Evarisk/Digirisk/commit/9be0d518)
* [#5838] [RiskLibrary] style: famille de risque en titre de colonne de l'onglet des modèles [`27805f82`](https://github.com/Evarisk/Digirisk/commit/27805f82)
* [#5838] [RiskLibrary] add: export Excel de la grille de synthèse de la bibliothèque des risques [`cdf1f7dd`](https://github.com/Evarisk/Digirisk/commit/cdf1f7dd)
* [#5324] [RPS] feat: questionnaires RPS publics par catégorie de poste, moyenne par unité de travail et méthode dans le document unique [`9572c0b4`](https://github.com/Evarisk/Digirisk/commit/9572c0b4)
* [#5795] [Navigation] fix: noms des GP/UT coupés au milieu des mots dans l'arbre [`6b5b32b8`](https://github.com/Evarisk/Digirisk/commit/6b5b32b8)
* [Documents] fix: génération PDF manuelle soumise au droit de générer le document [`5ebc88cf`](https://github.com/Evarisk/Digirisk/commit/5ebc88cf)
* [#5873] [RPS] fix: réponses de la grille écoutées sur toute la page, plus perdues à la relecture de la liste des risques [`52628b0c`](https://github.com/Evarisk/Digirisk/commit/52628b0c)
* [#5871] [DocumentUnique] fix: noms d'entrée du ZIP du Document unique avec des « / », aussi sur un serveur Windows [`6ad59836`](https://github.com/Evarisk/Digirisk/commit/6ad59836)
* [#5866] [DocumentUnique] feat: modale de progression de la génération du Document unique, une fiche GP/UT par requête [`e4da333c`](https://github.com/Evarisk/Digirisk/commit/e4da333c)
* [#5745] [RiskAssessmentDocument] feat: complete risk assessment document in native PDF (DU PDF) [`34e25b5a`](https://github.com/Evarisk/Digirisk/commit/34e25b5a)
* [#5745] [RiskAssessmentDocument] feat: card texts laid out as in the PDF and site plans in the Saturne media block [`5c3e7f94`](https://github.com/Evarisk/Digirisk/commit/5c3e7f94)
* [#5745] [Ticket] rework: draw the ticket QR code once per address for the groupment and work unit sheets [`27a2d18b`](https://github.com/Evarisk/Digirisk/commit/27a2d18b)
* [#5745] [RiskAssessmentDocument] fix: user guide and CSE presentation no longer rebuild the archive [`23e8def7`](https://github.com/Evarisk/Digirisk/commit/23e8def7)
