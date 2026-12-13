<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Rapport de l'import des données de l'ancienne application (F6.5) : pour chaque ancienne table, nombre de lignes lues,
 * importées et ignorées (avec la raison) ; plats créés ; points à signaler à l'administrateur (repas en double,
 * données hors des règles actuelles…).
 */
final class RapportImport
{
    /** @var array<string, array{lues: int, importees: int, ignorees: array<string, int>}> */
    private array $tables = [];

    private int $platsCrees = 0;

    /** @var list<string> */
    private array $signalements = [];

    public function lire(string $table, int $nombre = 1): void
    {
        $this->table($table);
        $this->tables[$table]['lues'] += $nombre;
    }

    public function importer(string $table, int $nombre = 1): void
    {
        $this->table($table);
        $this->tables[$table]['importees'] += $nombre;
    }

    public function ignorer(string $table, string $raison, int $nombre = 1): void
    {
        $this->table($table);
        if (0 === $nombre) {
            return;
        }
        $this->tables[$table]['ignorees'][$raison] = ($this->tables[$table]['ignorees'][$raison] ?? 0) + $nombre;
    }

    public function creerPlats(int $nombre): void
    {
        $this->platsCrees += $nombre;
    }

    public function signaler(string $message): void
    {
        $this->signalements[] = $message;
    }

    /** @return list<string> anciennes tables, dans l'ordre de l'import */
    public function getTables(): array
    {
        return array_keys($this->tables);
    }

    public function getLues(string $table): int
    {
        return $this->tables[$table]['lues'] ?? 0;
    }

    public function getImportees(string $table): int
    {
        return $this->tables[$table]['importees'] ?? 0;
    }

    public function getIgnorees(string $table): int
    {
        return array_sum($this->getRaisons($table));
    }

    /** @return array<string, int> nombre de lignes ignorées, par raison */
    public function getRaisons(string $table): array
    {
        return $this->tables[$table]['ignorees'] ?? [];
    }

    /** Chaque ligne lue est-elle importée ou ignorée pour une raison donnée ? */
    public function estEquilibre(string $table): bool
    {
        return $this->getLues($table) === $this->getImportees($table) + $this->getIgnorees($table);
    }

    public function getPlatsCrees(): int
    {
        return $this->platsCrees;
    }

    /** @return list<string> */
    public function getSignalements(): array
    {
        return $this->signalements;
    }

    private function table(string $table): void
    {
        $this->tables[$table] ??= ['lues' => 0, 'importees' => 0, 'ignorees' => []];
    }
}
