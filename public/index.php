<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Cantine;
use App\Database;

Flight::set('flight.views.path', __DIR__ . '/../views');

function afficherAccueil(?string $message, string $type, array $saisie = [], string $dateJour = '2026-03-02'): void
{
    $pdo = Database::connexion();

    Flight::render('accueil', [
        'reservations' => $pdo->query('SELECT * FROM reservations ORDER BY date_debut, id')->fetchAll(),
        'menus' => $pdo->query('SELECT code, libelle, prix FROM menus ORDER BY prix')->fetchAll(),
        'message' => $message,
        'type' => $type,
        'saisie' => $saisie,
        'dateJour' => $dateJour,
    ]);
}

// Page d'accueil : formulaire de réservation et liste des réservations.
Flight::route('GET /', function () {
    afficherAccueil(null, 'succes', [], '2026-03-02');
});

// T1 + T2 + T3 + T5 : réservation avec contrôles R1-R4, calcul R5-R7, enregistrement.
Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();

    $clientBrut = (string) ($donnees['client'] ?? '');
    $menu = (string) ($donnees['menu'] ?? '');
    $couvertsBrut = (string) ($donnees['couverts'] ?? '');
    $dateDebut = (string) ($donnees['date_debut'] ?? '');
    $dateFin = (string) ($donnees['date_fin'] ?? '');
    $dateJour = (string) ($donnees['date_jour'] ?? '2026-03-02');

    $saisie = [
        'client' => $clientBrut,
        'menu' => $menu,
        'couverts' => $couvertsBrut,
        'date_debut' => $dateDebut,
        'date_fin' => $dateFin,
    ];

    $erreur = function (string $message) use ($saisie, $dateJour): void {
        afficherAccueil($message, 'erreur', $saisie, $dateJour);
    };

    // Date du jour : paramètre obligatoire pour les contrôles.
    if (!Cantine::estDateValide($dateJour)) {
        $erreur('R2 : la date du jour est invalide.');
        return;
    }

    // R1 : saisies correctes
    $client = Cantine::normaliserClient($clientBrut);
    $longueurClient = mb_strlen($client);
    if ($longueurClient < 1 || $longueurClient > 40) {
        $erreur('R1 : le nom du client doit contenir de 1 à 40 caractères (espaces de début et de fin enlevés).');
        return;
    }

    if (!preg_match('/^\d+$/', $couvertsBrut)) {
        $erreur('R1 : le nombre de couverts par jour doit être un entier entre 1 et 50.');
        return;
    }
    $couverts = (int) $couvertsBrut;
    if ($couverts < 1 || $couverts > Cantine::COUVERTS_MAX) {
        $erreur('R1 : le nombre de couverts par jour doit être un entier entre 1 et 50.');
        return;
    }

    $pdo = Database::connexion();
    $stmtMenu = $pdo->prepare('SELECT code, prix FROM menus WHERE code = :code');
    $stmtMenu->execute([':code' => $menu]);
    $menuRow = $stmtMenu->fetch();
    if ($menuRow === false) {
        $erreur('R1 : le menu choisi est inconnu.');
        return;
    }

    // R2 : dates correctes
    if (!Cantine::estDateValide($dateDebut) || !Cantine::estDateValide($dateFin)) {
        $erreur('R2 : les dates doivent être au format AAAA-MM-JJ et exister vraiment.');
        return;
    }

    $ecartDebutFin = Cantine::ecartJours($dateDebut, $dateFin);
    if ($ecartDebutFin < 0) {
        $erreur('R2 : la date de fin ne doit pas être avant la date de début.');
        return;
    }

    $nbJours = $ecartDebutFin + 1;
    if ($nbJours > Cantine::DUREE_MAX) {
        $erreur('R2 : la durée doit être d\'au plus 5 jours (premier et dernier jour compris).');
        return;
    }

    // R3 : délai de préparation
    $ecartDepuisJour = Cantine::ecartJours($dateJour, $dateDebut);
    if ($ecartDepuisJour < 2) {
        $erreur('R3 : le premier jour doit tomber au moins 2 jours après la date du jour.');
        return;
    }

    // R4 : disponibilité
    $stmtSomme = $pdo->prepare(
        'SELECT COALESCE(SUM(couverts), 0) FROM reservations '
        . "WHERE statut = 'confirmee' AND date_debut <= :jour AND date_fin >= :jour"
    );
    $jour = new DateTime($dateDebut);
    for ($i = 0; $i < $nbJours; $i++) {
        $jourTexte = $jour->format('Y-m-d');
        $stmtSomme->execute([':jour' => $jourTexte]);
        $dejaReserves = (int) $stmtSomme->fetchColumn();
        if ($dejaReserves + $couverts > Cantine::CAPACITE_JOUR) {
            $erreur(
                'R4 : la cuisine ne peut pas servir ' . ($dejaReserves + $couverts)
                . ' couverts le ' . $jourTexte . ' (maximum ' . Cantine::CAPACITE_JOUR . ').'
            );
            return;
        }
        $jour->modify('+1 day');
    }

    // B1 (bonus) : pas de chevauchement pour un même client
    $stmtChevauchement = $pdo->prepare(
        'SELECT client FROM reservations '
        . "WHERE statut = 'confirmee' AND date_debut <= :fin AND date_fin >= :debut"
    );
    $stmtChevauchement->execute([
        ':debut' => $dateDebut,
        ':fin' => $dateFin,
    ]);
    $clientNormalise = mb_strtolower($client);
    foreach ($stmtChevauchement->fetchAll() as $existante) {
        if (mb_strtolower(trim((string) $existante['client'])) === $clientNormalise) {
            $erreur('B1 : ce client a déjà une réservation confirmée qui se chevauche avec cette période.');
            return;
        }
    }

    // R5-R7 : calcul du montant
    $montant = Cantine::calculerMontant((int) $menuRow['prix'], $couverts, $dateDebut, $dateFin, $dateJour);

    // Enregistrement
    $stmtInsert = $pdo->prepare(
        'INSERT INTO reservations (client, menu, couverts, date_debut, date_fin, montant, statut, date_reservation, date_annulation, remboursement) '
        . "VALUES (:client, :menu, :couverts, :date_debut, :date_fin, :montant, 'confirmee', :date_reservation, NULL, 0)"
    );
    $stmtInsert->execute([
        ':client' => $client,
        ':menu' => $menu,
        ':couverts' => $couverts,
        ':date_debut' => $dateDebut,
        ':date_fin' => $dateFin,
        ':montant' => $montant,
        ':date_reservation' => $dateJour,
    ]);

    afficherAccueil(
        'Réservation enregistrée pour ' . $client . ' : ' . Cantine::formatAriary($montant) . '.',
        'succes',
        [],
        $dateJour
    );
});

// T6 : annulation avec remboursement (R8).
Flight::route('POST /annuler/@id', function (string $id) {
    $donnees = Flight::request()->data->getData();
    $dateJour = (string) ($donnees['date_jour'] ?? '2026-03-02');

    $erreur = function (string $message) use ($dateJour): void {
        afficherAccueil($message, 'erreur', [], $dateJour);
    };

    if (!Cantine::estDateValide($dateJour)) {
        $erreur('R2 : la date du jour est invalide.');
        return;
    }

    if (!preg_match('/^\d+$/', $id)) {
        $erreur('R8 : numéro de réservation inconnu.');
        return;
    }

    $pdo = Database::connexion();
    $stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
    $stmt->execute([':id' => (int) $id]);
    $reservation = $stmt->fetch();

    if ($reservation === false) {
        $erreur('R8 : numéro de réservation inconnu.');
        return;
    }

    if ($reservation['statut'] === 'annulee') {
        $erreur('R8 : cette réservation est déjà annulée.');
        return;
    }

    $ecart = Cantine::ecartJours($dateJour, (string) $reservation['date_debut']);
    if ($ecart < 0) {
        $erreur('R8 : la réservation a déjà commencé, annulation refusée.');
        return;
    }

    if ($ecart >= 7) {
        $pourcentage = 100;
    } elseif ($ecart >= 3) {
        $pourcentage = 50;
    } else {
        $pourcentage = 0;
    }

    $remboursement = intdiv((int) $reservation['montant'] * $pourcentage, 100);

    $stmtUpdate = $pdo->prepare(
        "UPDATE reservations SET statut = 'annulee', date_annulation = :date_annulation, remboursement = :remboursement "
        . 'WHERE id = :id'
    );
    $stmtUpdate->execute([
        ':date_annulation' => $dateJour,
        ':remboursement' => $remboursement,
        ':id' => (int) $reservation['id'],
    ]);

    afficherAccueil(
        'Réservation n° ' . $reservation['id'] . ' annulée. Remboursement : ' . Cantine::formatAriary($remboursement) . ' (' . $pourcentage . ' %).',
        'succes',
        [],
        $dateJour
    );
});

Flight::start();
