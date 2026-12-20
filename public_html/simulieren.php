<?php
require_once __DIR__ . '/../includes/Subvention.php';
require_once __DIR__ . '/../includes/auth.php';

// Vor jeder Berechnung: Login und bei POST das CSRF-Token prüfen.
auth_erforderlich();

// Zweite Ansicht des Simulators: verbandsweite Jahresbeiträge
if (($_GET['ansicht'] ?? '') === 'jahr') {
    require __DIR__ . '/partials/jahresbeitraege.php';
    exit;
}

// Dritte Ansicht: erwartete Subventionen aller Events eines Jahres
if (($_GET['ansicht'] ?? '') === 'events') {
    require __DIR__ . '/partials/events_jahr.php';
    exit;
}

$pageTitle = 'Simulator';

$params = [
    'anlassname'        => '',
    'anzahl_teilnehmer' => 10,
    'anzahl_tage'       => 3,
    'trainerart'        => 'js_trainer',
    'eventart'          => 'lager',
    'uebernachtung'     => 1,
    'stunden_pro_tag'   => 4,
    'lektionen_pro_tag' => 6,
    'anzahl_trainer'    => 1,
];

// Aktive Subventionen laden. Der Event-Simulator behandelt nur event-basierte
// Berechnungstypen – verbandsweite Pauschalen/Jahresbeiträge gehören in die
// Ansicht «Jahresbeiträge» (?ansicht=jahr) und würden ein Event-Total verfälschen.
$alleSubv = array_values(array_filter(
    Subvention::alle(),
    fn($s) => !in_array($s['berechnungstyp'] ?? 'additiv', Subvention::JAHRESTYPEN, true)
));
$typen    = array_column($alleSubv, 'berechnungstyp');
$brauchtUebernachtung = in_array('js_teilnehmertag', $typen, true);
$brauchtStunden       = in_array('js_teilnehmerstunde', $typen, true);
$brauchtLektionen     = in_array('zks_ausbildungseinheit', $typen, true);
$brauchtTrainer       = in_array('nwf_trainertag', $typen, true);

$ergebnisse = null;
$fehler     = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $params = [
        'anlassname'        => trim($_POST['anlassname'] ?? ''),
        'anzahl_teilnehmer' => max(1, (int)($_POST['anzahl_teilnehmer'] ?? 1)),
        'anzahl_tage'       => max(1, (int)($_POST['anzahl_tage']       ?? 1)),
        'trainerart'        => $_POST['trainerart'] ?? 'js_trainer',
        'eventart'          => $_POST['eventart']   ?? 'lager',
        'uebernachtung'     => isset($_POST['uebernachtung']) ? 1 : 0,
        'stunden_pro_tag'   => max(0, (int)($_POST['stunden_pro_tag']   ?? 0)),
        'lektionen_pro_tag' => max(0, (int)($_POST['lektionen_pro_tag'] ?? 0)),
        'anzahl_trainer'    => max(0, (int)($_POST['anzahl_trainer'] ?? 0)),
    ];

    if (!array_key_exists($params['trainerart'], Subvention::TRAINERARTEN)) {
        $fehler = 'Ungültige Trainerart.';
    } elseif (!array_key_exists($params['eventart'], Subvention::EVENTARTEN)) {
        $fehler = 'Ungültige Eventart.';
    } else {
        try {
            $alle = $alleSubv;
            if (empty($alle)) {
                $fehler = 'Keine aktiven Förderprogramme erfasst.';
            } else {
                $ergebnisse = [];
                foreach ($alle as $s) {
                    $ergebnisse[] = Subvention::berechnen($s['id'], $params);
                }
                usort($ergebnisse, function (array $a, array $b): int {
                    if ($a['berechtigt'] !== $b['berechtigt']) {
                        return (int)$b['berechtigt'] - (int)$a['berechtigt'];
                    }
                    return ($b['betrag'] ?? 0) <=> ($a['betrag'] ?? 0);
                });
            }
        } catch (Throwable $e) {
            error_log('[Subventionssimulator] Simulator Fehler: ' . $e->getMessage());
            $fehler = 'Beim Berechnen ist ein Fehler aufgetreten.';
        }
    }
}

$totalBerechtigt = $ergebnisse
    ? array_sum(array_map(fn($r) => $r['berechtigt'] ? $r['betrag'] : 0, $ergebnisse))
    : 0;

require __DIR__ . '/partials/header.php';
?>

<div class="mb-6">
  <h1 class="text-2xl font-semibold">Simulator</h1>
  <p class="text-sm text-muted mt-1">Berechne deine Förderbeiträge für ein konkretes Event</p>
</div>

<?php $simulatorAnsicht = 'event'; require __DIR__ . '/partials/simulator_tabs.php'; ?>

<!-- ── Eingabeformular ─────────────────────────────────────────── -->
<form method="post" action="/simulieren.php">
  <?= csrf_feld() ?>
  <section class="card mb-6">
    <h2 class="font-semibold mb-4">Event-Parameter</h2>
    <div class="grid grid-cols-1 gap-4 mb-4">
      <div>
        <label class="block text-sm font-medium mb-1">Anlassname</label>
        <input type="text" name="anlassname" required maxlength="200"
               value="<?= htmlspecialchars($params['anlassname']) ?>"
               placeholder="z.B. Sommerlager Zürichsee 2025"
               class="input">
      </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">

      <div>
        <label class="block text-sm font-medium mb-1">Teilnehmende</label>
        <input type="number" name="anzahl_teilnehmer" min="1" max="999" required
               value="<?= (int)$params['anzahl_teilnehmer'] ?>"
               class="input">
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Tage</label>
        <input type="number" name="anzahl_tage" min="1" max="365" required
               value="<?= (int)$params['anzahl_tage'] ?>"
               class="input">
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Trainerart</label>
        <select name="trainerart"
                class="input">
          <?php foreach (Subvention::TRAINERARTEN as $key => $label): ?>
          <option value="<?= $key ?>" <?= $params['trainerart'] === $key ? 'selected' : '' ?>>
            <?= htmlspecialchars($label) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label class="block text-sm font-medium mb-1">Eventart</label>
        <select name="eventart"
                class="input">
          <?php foreach (Subvention::EVENTARTEN as $key => $label): ?>
          <option value="<?= $key ?>" <?= $params['eventart'] === $key ? 'selected' : '' ?>>
            <?= htmlspecialchars($label) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>

    </div>

    <?php if ($brauchtUebernachtung || $brauchtStunden || $brauchtLektionen || $brauchtTrainer): ?>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mt-4 pt-4 border-t border-gray-100">
      <?php if ($brauchtUebernachtung): ?>
      <div class="flex items-center gap-2 pt-6">
        <input type="checkbox" name="uebernachtung" id="uebernachtung" value="1"
               <?= $params['uebernachtung'] ? 'checked' : '' ?>
               class="checkbox">
        <label for="uebernachtung" class="text-sm font-medium">Mit Übernachtung</label>
      </div>
      <?php endif; ?>
      <?php if ($brauchtStunden): ?>
      <div>
        <label class="block text-sm font-medium mb-1">Stunden / Tag</label>
        <input type="number" name="stunden_pro_tag" min="0" max="24"
               value="<?= (int)$params['stunden_pro_tag'] ?>"
               class="input">
        <p class="text-xs text-subtle mt-1">Für J+S Training (Teilnehmerstunden)</p>
      </div>
      <?php endif; ?>
      <?php if ($brauchtLektionen): ?>
      <div>
        <label class="block text-sm font-medium mb-1">Lektionen / Tag</label>
        <input type="number" name="lektionen_pro_tag" min="0" max="24"
               value="<?= (int)$params['lektionen_pro_tag'] ?>"
               class="input">
        <p class="text-xs text-subtle mt-1">Für ZKS Ausbildungseinheiten</p>
      </div>
      <?php endif; ?>
      <?php if ($brauchtTrainer): ?>
      <div>
        <label class="block text-sm font-medium mb-1">NWF-Trainer pro Tag</label>
        <input type="number" name="anzahl_trainer" min="0" max="50"
               value="<?= (int)$params['anzahl_trainer'] ?>"
               class="input">
        <p class="text-xs text-subtle mt-1">Anwesende NWF-Trainer; der Betrag gilt je Trainer und Tag</p>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="mt-4 flex justify-end">
      <button type="submit" class="btn btn--primary">
        Berechnen
      </button>
    </div>
  </section>
</form>

<?php if ($fehler): ?>
<div class="alert alert--error mb-6">
  <?= htmlspecialchars($fehler) ?>
</div>
<?php endif; ?>

<?php if ($ergebnisse !== null): ?>

<!-- ── Zusammenfassung ─────────────────────────────────────────── -->
<?php
$anzahlBerechtigt = count(array_filter($ergebnisse, fn($r) => $r['berechtigt']));
?>
<div class="alert alert--info px-5 py-4 mb-6">
  <div class="flex flex-wrap gap-6 items-center">
    <?php if ($params['anlassname'] !== ''): ?>
    <div class="w-full mb-1">
      <p class="text-xs uppercase tracking-wide font-medium opacity-70">Anlass</p>
      <p class="text-lg font-semibold"><?= htmlspecialchars($params['anlassname']) ?></p>
    </div>
    <?php endif; ?>
    <div>
      <p class="text-xs uppercase tracking-wide font-medium opacity-70">Förderberechtigt</p>
      <p class="text-2xl font-bold"><?= $anzahlBerechtigt ?> von <?= count($ergebnisse) ?></p>
    </div>
    <div>
      <p class="text-xs uppercase tracking-wide font-medium opacity-70">Möglicher Gesamtbetrag</p>
      <p class="text-2xl font-bold">CHF <?= number_format($totalBerechtigt, 2, '.', "'") ?></p>
    </div>
    <div class="text-xs opacity-60 ml-auto">
      <?= (int)$params['anzahl_teilnehmer'] ?> TN &nbsp;·&nbsp;
      <?= (int)$params['anzahl_tage'] ?> Tage &nbsp;·&nbsp;
      <?= htmlspecialchars(Subvention::TRAINERARTEN[$params['trainerart']]) ?> &nbsp;·&nbsp;
      <?= htmlspecialchars(Subvention::EVENTARTEN[$params['eventart']]) ?>
    </div>
  </div>
</div>

<!-- ── Ergebnis-Karten ─────────────────────────────────────────── -->
<div class="grid gap-4">
<?php foreach ($ergebnisse as $r): ?>

  <?php if ($r['berechtigt']): ?>
  <div class="card card--success" x-data="{ offen: false }">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
      <div>
        <div class="flex items-center gap-2 mb-1">
          <span class="badge badge--success">Förderberechtigt</span>
        </div>
        <h3 class="font-semibold"><?= htmlspecialchars($r['bezeichnung']) ?></h3>
        <p class="text-sm text-muted"><?= htmlspecialchars($r['foerderstelle']) ?></p>
      </div>
      <div class="sm:text-right sm:shrink-0">
        <p class="text-2xl font-bold text-success">CHF <?= number_format($r['betrag'], 2, '.', "'") ?></p>
        <button type="button" @click="offen = !offen"
                class="link text-xs mt-1 cursor-pointer">
          <span x-text="offen ? 'Aufschlüsselung verbergen' : 'Aufschlüsselung zeigen'">Aufschlüsselung zeigen</span>
        </button>
      </div>
    </div>

    <div x-show="offen" x-transition class="mt-4 border-t border-gray-100 pt-4">
      <table class="w-full text-sm">
        <tbody class="divide-y divide-gray-50">
          <?php foreach ($r['aufschluesselung'] as $zeile): ?>
          <tr class="<?= $zeile['wert'] == 0 ? 'text-subtle' : 'text-muted' ?>">
            <td class="py-1"><?= htmlspecialchars($zeile['label']) ?></td>
            <td class="py-1 text-right font-mono"><?php
              echo match ($zeile['format']) {
                  'faktor' => '× ' . number_format($zeile['wert'], 3),
                  'zahl'   => htmlspecialchars((string)(0 + $zeile['wert'])),
                  default  => 'CHF ' . number_format($zeile['wert'], 2, '.', "'"),
              };
            ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr class="font-semibold border-t border-gray-200">
            <td class="pt-2">Total</td>
            <td class="pt-2 amount">CHF <?= number_format($r['betrag'], 2, '.', "'") ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>

  <?php else: ?>
  <div class="card opacity-60">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
      <div>
        <div class="flex items-center gap-2 mb-1">
          <span class="badge badge--neutral">Nicht berechtigt</span>
          <span class="text-xs text-subtle"><?= htmlspecialchars($r['grund']) ?></span>
        </div>
        <h3 class="font-semibold text-muted"><?= htmlspecialchars($r['bezeichnung']) ?></h3>
        <p class="text-sm text-subtle"><?= htmlspecialchars($r['foerderstelle']) ?></p>
      </div>
      <p class="text-subtle font-mono sm:shrink-0">–</p>
    </div>
  </div>
  <?php endif; ?>

<?php endforeach; ?>
</div>

<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
