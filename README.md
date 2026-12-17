# Subtotal 4.2.0

## Contrats

À partir de Dolibarr 20, activez Contrats puis réactivez Subtotal après mise à jour pour installer la table `subtotal_contract` et actualiser les hooks et onglets. Les contrats existants démarrent sans annotation. Aucun fichier du core à remplacer.

Sur la fiche d’un contrat brouillon, utilisez **Ajouter un titre**, **Ajouter un sous-total** ou **Ajouter une ligne de texte** comme sur un devis. Le réglage d’ajout de blocs de Subtotal doit être actif. Le menu groupé, les boutons séparés, les niveaux et les textes prédéfinis suivent les mêmes réglages. Un titre peut précéder la première prestation. Ajoutez ensuite les prestations puis le sous-total du niveau correspondant. Choisissez une position avant une prestation ou en fin de contrat. Utilisez les flèches pour déplacer une annotation d’une prestation à la fois. Si le titre et le sous-total suivent tous deux la prestation, remontez le titre pour inclure son montant. Les annotations ajoutées sur la fiche se suppriment individuellement.

L’onglet **Sous-totaux** permet aussi de définir un bloc sur une plage existante. Avec le droit de création de contrats, sélectionnez sur un brouillon la première et la dernière prestation incluses, un niveau de 1 à 9 et un titre. Le sous-total additionne les montants HT natifs, chaque prestation une seule fois par bloc. Un texte libre se place avant ou après une prestation. Le droit de lecture suffit pour consulter les regroupements après validation.

- Modifier les bornes déplace ou redimensionne le bloc. À taille égale, les sous-titres et textes suivent le déplacement ou la duplication. Pour une autre taille, seules les bornes du titre choisi changent. Supprimer un titre conserve les autres annotations.
- Les bornes suivent les identifiants des lignes. Après suppression ou déplacement d’une prestation, corriger toute plage signalée comme invalide. Les montants manquants sont affichés par un tiret.
- À la création depuis un devis ou une commande par la fiche native, les titres non vides et les textes sont repris une fois pour le même tiers et la même entité, sous réserve des droits de lecture et de création. Le réglage CONTRACT_SUPPORT_PRODUCTS est respecté. Une correspondance ambiguë laisse le contrat sans annotations et affiche un avertissement.
- Aucune prestation créée ou déplacée par Subtotal. Le cycle de vie des services, la facturation, les modèles PDF/ODT et l’API restent inchangés. La structure reste attachée à l’entité du contrat et est supprimée avec lui.

Test isolé avec PDO SQLite : `php -d extension=pdo_sqlite test/contract_test.php`. Les verrous MySQL/MariaDB et le parcours web restent à vérifier sur instance.

## Documents commerciaux

Gestion des textes prédéfinis directement depuis les documents, avec un droit dédié.

Subtotal ajoute des titres, sous-titres, textes libres et sous-totaux aux propositions commerciales, commandes, factures et documents fournisseurs pris en charge par Dolibarr.

## Fonctionnalités

- organisation des lignes en blocs déplaçables ;
- niveaux de titres et de sous-totaux ;
- affichage des quantités, remises et marges par bloc ;
- gestion des blocs « Non compris » ;
- récapitulatifs PDF par titre ;
- prise en charge des factures de situation ;
- dictionnaire de textes libres isolé par entité ;
- API REST de lecture des sous-totaux.

La version 4.1.1 corrige les pages supplémentaires provoquées par le fond coloré d’un titre lors d’un saut de page automatique. Les sauts forcés avant les titres et les modèles de documents existants sont conservés ; aucune migration ni modification de réglage n’est nécessaire.

Pour les factures de situation, le rendu des titres, textes libres et sous-totaux suit le nombre réel de colonnes de la table Dolibarr. La marge d’un sous-total additionne la contribution de chaque ligne au prorata de son avancement dans la situation courante.

Sur les devis, commandes et factures ordinaires, la marge du sous-total utilise le calcul natif Dolibarr sur les lignes du bloc concerné. Les coûts portés par le document, y compris zéro, restent prioritaires sur le coût actuel du catalogue. Les blocs imbriqués suivent le même périmètre que le montant HT du sous-total.

Sur les fiches, le récapitulatif est regroupé dans une seule cellule : **Sous-total : titre | Prix de revient : valeur | Marge : valeur (taux %) | Montant HT : valeur**. Le titre correspond au niveau du sous-total. Le prix de revient et la marge apparaissent lorsque leur affichage est activé. Le taux de marge est calculé sur le prix de revient ; il n’est pas affiché lorsque ce coût est nul ou négatif. Le soulignage du titre ne s’applique pas à la marge.

Le sélecteur de titre permet d’insérer une ligne directement après un titre ou en fin de section selon le réglage choisi. En fin de section, une section sans sous-total se termine au titre suivant de niveau égal ou supérieur. Les libellés longs restent consultables dans un sélecteur de largeur bornée.

## Textes prédéfinis depuis les documents

Dans « Ajouter un texte libre », les deux sélecteurs utilisent le Select2 natif Dolibarr lorsqu’il est activé. Le « + » avant « ou saisir une description » ouvre une seconde modale de gestion : recherche, pagination, création, modification, activation et suppression confirmée. Le libellé est obligatoire (255 caractères maximum) ; le contenu reste facultatif. L’éditeur HTML natif est utilisé lorsqu’il est disponible et activé, avec une zone de texte sinon.

Après fermeture, les choix sont actualisés sans effacer la description personnalisée ni changer le bloc choisi. Un modèle ajouté n’est pas sélectionné automatiquement. Seul un choix explicite charge son contenu dans l’éditeur ; « OK » copie le texte final dans le document. Les modifications ultérieures du dictionnaire ne changent pas les documents existants.

Le nettoyage HTML conserve la mise en forme textuelle, les listes et les tableaux ; les styles CSS, liens et ressources embarquées sont retirés lors de la copie ou de l’enregistrement.

Ce parcours est réservé aux utilisateurs internes. Les utilisateurs externes n’accèdent ni aux modèles prédéfinis, ni à leur gestion, ni à leur insertion, y compris par appel direct.

Après mise à jour des fichiers, actualisez les définitions natives des droits en ouvrant les permissions d’un utilisateur ou d’un groupe (Dolibarr enregistre les droits manquants du module actif). Attribuez **Gérer les textes prédéfinis** (`10477701`) aux utilisateurs ou groupes concernés ; ce droit n’est pas attribué par défaut. Le « + » exige aussi un utilisateur interne et les droits de lecture/modification du document brouillon. L’utilisation des modèles existants ne nécessite pas ce droit. Une réactivation native du module reste possible et conserve ses réglages.

Le dictionnaire administratif existant et sa table sont conservés. Les textes restent propres à l’entité courante, même si le document est partagé depuis une autre entité. Les enregistrements concurrents sont refusés ; la saisie est conservée pour permettre sa reprise.

## Compatibilité

- Dolibarr 16 ou version ultérieure ;
- PHP 7.0 ou version ultérieure ;
- Dolibarr 20+ et PHP 8.0+ recommandés.

La matrice détaillée est disponible dans l’onglet **Compatibilité** des réglages du module.

## Installation

Placez le répertoire `subtotal` dans le répertoire des modules externes de Dolibarr, puis activez **Sous-Total** depuis la liste des modules. Les réglages sont accessibles depuis l’unique roue dentée du module.

La désactivation conserve les constantes et choix administrateur. Elle ne purge ni les réglages ni les lignes historiques identifiées par le `special_code` `104777`.

## Maintenance

Le test `php test/pdf_title_pagination_test.php /chemin/vers/tcpdf.php` vérifie les sauts automatiques et forcés avec le moteur TCPDF natif et des services Dolibarr simulés. Un second argument peut désigner un répertoire existant pour exporter les PDF de contrôle ; ce test ne remplace pas la régénération sur l’instance.

Les anciennes migrations web ont été remplacées par des commandes CLI en lecture seule par défaut dans `scripts/maintenance/`. Utilisez `--execute` uniquement après sauvegarde et précisez toujours l’entité ciblée. Les migrations objet exigent également `--user-id=<administrateur>`.

## Sécurité et Multicompany

Les actions Ajax et l’API contrôlent le module, les droits natifs du document parent, son entité et le périmètre des utilisateurs externes. Les PDF et récapitulatifs sont écrits dans le répertoire documentaire de l’entité propriétaire.

## Licence

GNU GPL v3 ou ultérieure.
