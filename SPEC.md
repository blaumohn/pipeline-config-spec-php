# Pipeline-Config-Spec

Deutsch | [English](SPEC.en.md)

Diese Spec beschreibt die Regeln der `pipeline-config-spec-php`-Bibliothek:
wie Konfigurationswerte aufgelöst, zusammengeführt und validiert werden.
Die PHP-Bibliothek ist die maßgebliche Umsetzung dieser Spec.

---

## Auflösungsregeln

### R-01 Dateistruktur

YAML-Konfigurationsdateien sind gruppenbasiert. Die oberste Ebene enthält
Gruppen aus `variable-groups`; darunter stehen die Variablen.

```yaml
smtp:
  SMTP_FROM_EMAIL: kontakt@example.test
sftp:
  SFTP_PORT: "22"
```

### R-02 Auflösungsreihenfolge

Vier Schichten werden in aufsteigender Priorität zusammengeführt.
Höhere Schichten überschreiben niedrigere.

| Priorität | Schicht                          | Quellen-Typ |
|-----------|----------------------------------|-------------|
| 1 (niedrigste) | Manifest-Default            | `default`   |
| 2         | `<pipeline-ordner>/<pipeline>.yaml` | `file`   |
| 3         | `<site-basis>/.local/<pipeline>.yaml` | `local` |
| 4 (höchste) | CLI-Overrides                  | `cli`       |

Die Orte der Quellen sind getrennt wählbar, jeweils relativ zur Projektwurzel:

| Ort              | Angabe        | Default                        | gelesene Datei                        |
|------------------|---------------|--------------------------------|---------------------------------------|
| Manifest-Ordner  | `configDir`   | `pipeline-config`              | `<configDir>/manifest.yaml`           |
| Pipeline-Ordner  | `pipelineDir` | Manifest-Ordner (`configDir`)  | `<pipelineDir>/<pipeline>.yaml`       |
| Site-Basisordner | `localBase`   | Projektwurzel                  | `<localBase>/.local/<pipeline>.yaml`  |

Ohne `pipelineDir` und `localBase` gilt also: Manifest und
`<pipeline>.yaml` liegen in `pipeline-config/`, die lokale Schicht in
`.local/` der Projektwurzel. Ein leerer Wert (auch `/` oder `./`) bedeutet
für `pipelineDir` den Manifest-Ordner und für `localBase` die
Projektwurzel. Die lokale Datei liegt immer unter `.local/`, damit bleibt
die Erkennung nach R-05 gültig. `sources` nennt den vollen gelesenen Pfad.

### R-03 Merge-Regel

Pro Variable gewinnt der Wert der zuletzt angewendeten Schicht.
Der Quellen-Eintrag (`sources`) wird gemeinsam mit dem Wert übernommen.

### R-04 Fehlende Datei

Fehlt `<pipeline-ordner>/<pipeline>.yaml` (Default
`pipeline-config/<pipeline>.yaml`) oder `<site-basis>/.local/<pipeline>.yaml`
(Default `.local/<pipeline>.yaml` in der Projektwurzel),
wird die Datei stillschweigend übersprungen. Es wird kein Fehler ausgelöst.
Die Auflösung fährt mit den verbleibenden Schichten fort.
Ein fehlendes `manifest.yaml` im Manifest-Ordner ist dagegen ein Fehler.

### R-05 Quellen-Typ-Erkennung

Der gespeicherte Quellen-Wert wird nachträglich klassifiziert:

| Wert                     | Erkannter Typ |
|--------------------------|---------------|
| `'cli'`                  | `cli`         |
| `'default'`              | `default`     |
| Pfad mit `/.local/`      | `local`       |
| sonstiger nicht-leerer Pfad | `file`     |
| leer                     | `unknown`     |

---

## Validierungsregeln

Die Validierung prüft den vollständig aufgelösten Snapshot aller Phasen
einer Pipeline, bevor ein Wert zurückgegeben oder eine Datei geschrieben wird.

### V-01 Pflicht-Präsenz

Jede Variable, die in irgendeiner Phase der Pipeline gefordert ist, muss
im Snapshot vorhanden sein.

Fehlermeldung: `Fehlende Pflicht-Variable: <VAR>`

### V-02 Kein Leerstring

Ein vorhandener Wert darf nicht der leere String `""` sein.

Fehlermeldung: `Leerer Wert nicht erlaubt: <VAR>`

### V-03 Quellenregel

Ist `sources` für eine Variable gesetzt, muss der erkannte Quellen-Typ
des tatsächlich gelieferten Wertes in der erlaubten Liste stehen.

Fehlermeldung: `Variable in falscher Quelle: <VAR> (<source>, erlaubt: <policy>)`

### V-04 Keine überflüssigen Variablen

Der Snapshot darf keine Variablen enthalten, die nicht im Manifest der
Pipeline definiert sind.

Fehlermeldung: `Überflüssige Variable: <VAR>`

### V-05 Manifest-Default umgeht Quellenregel

Ein Wert, der durch einen Manifest-Default eingesetzt wurde (Quellen-Typ
`default`), ist immer gültig — unabhängig von einer `sources`-Einschränkung.
Defaults gelten als vom Manifest autorisiert.

---

## Manifest-Regeln

### M-01 Pflichtabschnitte

`manifest.yaml` muss die drei Abschnitte `variable-groups`, `phases`
und `pipelines` enthalten.

### M-02 Gruppenstruktur

Jede Variable in einer Gruppe kann optionale Felder enthalten:

- `sources` — erlaubte Quellen-Typen: `cli`, `local`, `file`
- `default` — Standardwert als Fallback (Quellen-Typ `default`)
- `meta` — Dokumentationsfeld, hat keinen Einfluss auf die Auflösung:
  - `desc` — kurze Beschreibung der Variable
  - `notes` — ausführliche Hinweise
  - `example` — Beispielwert

### M-03 Phasenregeln und Pipeline-Overrides

Phasenzuweisungen bestimmen, welche Variablen einer Gruppe aktiv sind:

- `*` — alle Variablen der Gruppe
- `[VAR1, VAR2]` — Teilauswahl

Pipeline-spezifische Phasenregeln unter `pipelines.<pipeline>.<phase>`
ergänzen die gemeinsamen Regeln aus `phases.<phase>` additiv.
Die Variable-Mengen beider Ebenen werden vereinigt.

### M-04 Disjunktheit

Dieselbe Variable darf nicht gleichzeitig in `phases.<phase>` und
`pipelines.<pipeline>.<phase>` stehen. Überlappungen werden beim
Auflösen erkannt.

Fehlermeldung: `Disjunktheitsverletzung: <VAR> in common.<phase> und <pipeline>.<phase>`

### M-05 Pipeline-Name `common` verboten

Der Name `common` ist als interner Bezeichner reserviert und darf nicht
als Pipeline-Name im Manifest verwendet werden.
