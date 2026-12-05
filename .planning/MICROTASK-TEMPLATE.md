# Micro-Task: <ID> – <Kurztitel>

> Regeln: max. ~80 Zeilen Code, keine Architekturentscheidungen, nur die genannten Dateien ändern.

## Ziel
<Ein Satz: was danach funktioniert>

## Betroffene Datei(en)
- `app/...` (neu | ändern)

## Signatur
```php
public function exampleMethod(Type $param): ReturnType
```

## Eingaben / Ausgaben
| Eingabe | Typ | Beschreibung |
|---|---|---|
| `$param` | `Type` | ... |

**Ausgabe:** `ReturnType` – ...
**Fehlerfälle:** z. B. wirft `InvalidArgumentException` bei ...

## Kontext-Dateien (mitgeben)
- `app/Models/...`
- `database/migrations/...`

## Abnahme (Pest-Test, muss grün sein)
Datei: `tests/Feature/<Name>Test.php`
```php
<?php

it('does the expected thing', function () {
    // Arrange
    // Act
    // Assert
    expect(true)->toBeTrue();
});
```
Befehl: `php artisan test --filter=<Name>`

## Nicht anfassen
- Keine neuen Pakete, keine Änderungen an Config/Migrationen außer den genannten.
