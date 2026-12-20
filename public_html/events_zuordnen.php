<?php
require_once __DIR__ . '/../includes/Event.php';
require_once __DIR__ . '/../includes/Subvention.php';
require_once __DIR__ . '/../includes/auth.php';

// Session starten und Login erzwingen, BEVOR der POST verarbeitet wird –
// sonst liefert auth_benutzer_id() unten 0 und das Speichern verletzt den
// Fremdschlüssel auf benutzer(id). Gleiches Muster wie in erfassen.php.
auth_erforderlich();

$id    = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$fehler = [];

// POST: Zuordnung speichern
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $event_id = (int)($_POST['event_id'] ?? 0);
    try {
        Event::zuordnungSpeichern($event_id, $_POST['subventionen'] ?? [], auth_benutzer_id() ?: null);
        header('Location: /events.php?gespeichert=1');
        exit;
    } catch (Throwable $e) {
        error_log('[Subventionssimulator] zuordnungSpeichern() Fehler: ' . $e->getMessage());
        $fehler[] = 'Beim Speichern ist ein Fehler aufgetreten. Details im Server-Log.';
    }
}

$event = $id ? Event::laden($id) : null;
$pageTitle = 'Subventionen zuteilen';

require __DIR__ . '/partials/header.php';
?>

<div class="mb-6">
  <a href="/events.php" class="text-sm link-muted">&larr; Zurück zu den Events</a>
</div>

<?php if (!$event): ?>
  <p class="empty-state">Event nicht gefunden.</p>
<?php else: ?>

  <?php
    $subventionen = Subvention::alle();
    $zugeordnet   = Event::zugeordneteSubventionIds($id);
  ?>

  <div class="mb-6">
    <div class="flex items-center gap-2 mb-1">
      <span class="badge <?= Event::STATUS_BADGE[$event['status']] ?? 'badge--neutral' ?>">
        <?= htmlspecialchars(Event::STATUS[$event['status']] ?? $event['status']) ?>
      </span>
      <?php if ($event['klasse_bezeichnung']): ?>
      <span class="text-xs text-muted"><?= htmlspecialchars($event['klasse_bezeichnung']) ?></span>
      <?php endif; ?>
    </div>
    <h1 class="text-2xl font-semibold"><?= htmlspecialchars($event['bezeichnung']) ?></h1>
    <p class="text-sm text-muted mt-1">
      <?= date('d.m.Y', strtotime($event['datum_von'])) ?>
      <?php if ($event['datum_bis'] && $event['datum_bis'] !== $event['datum_von']): ?>
        &ndash; <?= date('d.m.Y', strtotime($event['datum_bis'])) ?>
      <?php endif; ?>
      <?php if ($event['ort']): ?>
        &middot; <?= htmlspecialchars($event['ort']) ?>
      <?php endif; ?>
    </p>
  </div>

  <?php if ($fehler): ?>
  <div class="alert alert--error mb-6">
    <?php foreach ($fehler as $f): ?><div><?= htmlspecialchars($f) ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>

  <form method="post" action="/events_zuordnen.php?id=<?= $event['id'] ?>">
    <?= csrf_feld() ?>
    <input type="hidden" name="event_id" value="<?= $event['id'] ?>">

    <h2 class="text-sm font-medium mb-1">Welche Subventionen kommen für dieses Event zum Tragen?</h2>
    <p class="text-xs text-muted mb-3">
      Vorbelegt mit dem <a href="/events_standard.php" class="link">Standard</a>
      <?= $event['klasse_bezeichnung'] ? 'der Klasse ' . htmlspecialchars($event['klasse_bezeichnung']) : '' ?>.
      Abweichungen gelten nur für dieses Event.
    </p>

    <?php if (empty($subventionen)): ?>
      <p class="text-muted text-sm">Noch keine Subventionen erfasst.
        <a href="/erfassen.php" class="link">Jetzt erfassen</a>
      </p>
    <?php else: ?>
      <div class="grid gap-2 mb-6">
        <?php foreach ($subventionen as $s): ?>
        <label class="card flex items-start gap-3 px-4 py-3 cursor-pointer hover:bg-gray-50">
          <input type="checkbox" name="subventionen[]" value="<?= $s['id'] ?>"
                 class="checkbox mt-1"
                 <?= in_array((int)$s['id'], $zugeordnet, true) ? 'checked' : '' ?>>
          <span>
            <span class="font-medium"><?= htmlspecialchars($s['bezeichnung']) ?></span>
            <span class="block text-sm text-muted"><?= htmlspecialchars($s['foerderstelle']) ?></span>
          </span>
        </label>
        <?php endforeach; ?>
      </div>

      <div class="flex gap-2">
        <button type="submit"
                class="btn btn--primary btn--sm">
          Zuordnung speichern
        </button>
        <a href="/events.php" class="btn btn--secondary">
          Abbrechen
        </a>
      </div>
    <?php endif; ?>
  </form>

<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
