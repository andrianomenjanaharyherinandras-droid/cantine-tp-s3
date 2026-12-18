<?php

declare(strict_types=1);

namespace App;

use DateTime;

final class Cantine
{
    public const CAPACITE_JOUR = 120;
    public const COUVERTS_MAX = 50;
    public const DUREE_MAX = 5;

    public static function normaliserClient(string $client): string
    {
        return trim($client);
    }

    public static function estDateValide(string $date): bool
    {
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /**
     * Nombre de jours entre $debut et $fin (fin - debut). Peut être négatif.
     */
    public static function ecartJours(string $debut, string $fin): int
    {
        $a = new DateTime($debut);
        $b = new DateTime($fin);
        return (int) $a->diff($b)->format('%r%a');
    }

    /**
     * Nombre de jours d'une période, premier et dernier jour compris.
     * Retourne 0 si fin < debut.
     */
    public static function nombreJours(string $dateDebut, string $dateFin): int
    {
        $ecart = self::ecartJours($dateDebut, $dateFin);
        if ($ecart < 0) {
            return 0;
        }
        return $ecart + 1;
    }

    /**
     * Calcule le montant total (R5, R6, R7).
     */
    public static function calculerMontant(
        int $prixCouvert,
        int $couverts,
        string $dateDebut,
        string $dateFin,
        string $dateJour
    ): int {
        $jours = self::nombreJours($dateDebut, $dateFin);
        $repas = $couverts * $jours;

        // R5 : prix de base
        $montant = $repas * $prixCouvert;

        // R5 : majoration express si écart 2 à 4 jours
        $ecart = self::ecartJours($dateJour, $dateDebut);
        if ($ecart >= 2 && $ecart <= 4) {
            $montant += intdiv($repas * $prixCouvert * 10, 100);
        }

        // R6 : remise grand groupe si repas >= 100
        if ($repas >= 100) {
            $montant -= intdiv($montant * 10, 100);
        }

        // R7 : arrondi à la centaine d'Ariary supérieure
        $reste = $montant % 100;
        if ($reste !== 0) {
            $montant += 100 - $reste;
        }

        return $montant;
    }

    public static function formatAriary(int $montant): string
    {
        return number_format($montant, 0, '', ' ') . ' Ar';
    }
}
