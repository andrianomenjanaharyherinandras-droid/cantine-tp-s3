# NOTES du binôme

## Le binôme

| | Nom et prénom | Numéro d'étudiant | Identifiant GitHub ou GitLab |
|---|---|---|---|
| Étudiant A | ANDRIANOMENJANAHARY Herinandrasana Nambinintsoa | ETU4868 | ETU004868 |
| Étudiant B | RAKOTOHARIVELO Niriniaina Patrick | ETU4781 | ETU004781 |

Adresse du dépôt public : 

---

## Aide-mémoire

### Flight : lire un formulaire et réafficher la page

```php
Flight::route('POST /reserver', function () {
    $donnees = Flight::request()->data->getData();   // tableau : nom du champ => valeur
    $client = $donnees['client'] ?? '';              // '' si le champ est absent

    // ... contrôles, enregistrement ...

    Flight::render('accueil', [
        // mêmes clés que dans la route GET / : reservations, menus, message, type, saisie, dateJour
    ]);
});

Flight::route('POST /annuler/@id', function (string $id) {
    // $id vient de l'adresse : /annuler/6 donne '6'
});
```

### PDO : requête préparée

```php
$pdo = Database::connexion();

$stmt = $pdo->prepare('SELECT prix FROM menus WHERE code = :code');
$stmt->execute([':code' => $menu]);
$prix = $stmt->fetchColumn();        // false si aucune ligne

$stmt = $pdo->prepare('SELECT * FROM reservations WHERE id = :id');
$stmt->execute([':id' => $id]);
$ligne = $stmt->fetch();             // tableau, ou false si aucune ligne
```

- `INSERT` et `UPDATE` : même principe, avec `execute([...])`. `$pdo->lastInsertId()` donne le numéro créé.
- `SUM(colonne)` additionne, `COALESCE(SUM(colonne), 0)` donne 0 quand il n'y a aucune ligne.
- Les dates `AAAA-MM-JJ` se comparent comme du texte : `'2026-03-10' <= '2026-03-12'` est vrai, en PHP comme en SQL.

### Dates en PHP

```php
// Écart en jours entre deux dates (négatif si la seconde est avant la première)
$a = new DateTime('2026-03-02');
$b = new DateTime('2026-03-10');
$ecart = (int) $a->diff($b)->format('%r%a');      // 8

// Vérifier qu'une date existe vraiment
$d = DateTime::createFromFormat('!Y-m-d', $texte);
$valide = $d !== false && $d->format('Y-m-d') === $texte;   // 2026-02-30 : faux

// Passer au jour suivant
$jour = new DateTime('2026-03-10');
$jour->modify('+1 day');                           // 2026-03-11
```

### Argent : entiers seulement

```php
$dixPourCent = intdiv($montant * 10, 100);   // division entière : pas de virgule
```

Pour l'arrondi à la centaine supérieure, les résultats à obtenir sont : 4 950 → 5 000, 5 000 → 5 000, 5 001 → 5 100.
Cherchez une méthode avec `intdiv` ou avec `%` (le reste de la division), puis vérifiez-la sur ces trois valeurs.

---

## Nos décisions

- On met les routes (`GET /`, `POST /reserver`, `POST /annuler/@id`) dans `public/index.php` avec une fonction `afficherAccueil()` pour éviter de répéter le `Flight::render`.
- On met les calculs et validations dans `src/Cantine.php` (dates, écarts, et `calculerMontant()` pour R5-R7).
- Pour R1 à R4, on teste dans l'ordre et on s'arrête dès la première erreur avec le bon préfixe (`R1 :`, `R2 :`, etc.).
- Pour R4, on fait une boucle jour par jour et une requête préparée qui additionne les couverts des réservations `confirmee`. Si un seul jour dépasse 120, on refuse.
- Pour le prix (R5-R7), on fait tout en entiers : base, +10 % si délai entre 2 et 4 jours, -10 % si 100 repas ou plus, puis arrondi à la centaine supérieure avec `% 100`.
- Pour R8, on change juste le statut en `annulee` et on remplit `date_annulation` et `remboursement` sans rien supprimer.
- Pour B1 (bonus), on vérifie après R4 qu'il n'y a pas de chevauchement pour le même client (sans tenir compte des majuscules/minuscules).

---

## Réponses aux questions de réflexion

### Niveau 1

1. Les contrôles du navigateur se contournent facilement (inspecteur, Postman, etc.). Il faut donc toujours revérifier côté serveur en PHP pour éviter d'enregistrer des données fausses dans la base.
2. C'est filtré dans la requête SQL de R4 (et B1) avec `statut = 'confirmee'`. Si on l'oublie, les réservations annulées continuent de bloquer des places et Mme Hanta verrait des refus alors que la cuisine est disponible.
3. Un ordre fixe évite d'afficher plusieurs erreurs contradictoires : on corrige un problème à la fois. Par exemple, un nom vide avec une date de fin avant la date de début viole R1 et R2, mais seul `R1 : ...` s'affiche.

### Niveau 2

1. En Ariary, on n'a pas de centimes et les `float` donnent parfois des erreurs de calcul en PHP (`0.1 + 0.2 == 0.3` renvoie `false`). Les entiers avec `intdiv()` garantissent des montants exacts.
2. On garde un historique. Si on supprimait la ligne, on perdrait la trace de la réservation (dates, client) ainsi que les montants (prix payé et somme remboursée).
3. Ça rend les tests beaucoup plus simples et reproductibles : on peut rejouer exactement les jeux d'essai (avec `2026-03-02` ou `2026-03-06`) et tester les cas limites sans toucher à l'horloge du PC.