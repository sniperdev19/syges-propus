<?php
/**
 * Modale d'association manuelle parrain / filleul.
 * Inclus par responsable/parrainages.php : utilise $pdo, $dept et $memeSexe.
 */
$stmt = $pdo->prepare(
    'SELECT e.id, e.nom, e.prenom, e.niveau, e.sexe, f.nom AS filiere,
            (SELECT COUNT(*) FROM parrainages p WHERE p.parrain_id = e.id AND p.actif = 1) AS filleuls,
            (SELECT p.id FROM parrainages p WHERE p.filleul_id = e.id) AS pid
     FROM etudiants e JOIN filieres f ON f.id = e.filiere_id
     WHERE e.departement_id = ?' . resp_scope('e') . '
     ORDER BY f.nom, e.nom, e.prenom'
);
$stmt->execute([$dept]);
$annuaire = array_map(fn($e) => [
    'id' => (int)$e['id'], 'nom' => $e['nom'] . ' ' . $e['prenom'], 'niv' => $e['niveau'], 'sexe' => $e['sexe'],
    'fil' => $e['filiere'], 'nb' => (int)$e['filleuls'], 'pid' => (int)$e['pid'],
], $stmt->fetchAll());
?>
<div class="modal-overlay" id="modal-pair">
  <div class="modal" style="max-width:560px">
    <div class="modal-header">
      <i class="fas fa-people-arrows" style="color:var(--c-primary-600)"></i>
      <h4 id="pair-title">Associer</h4>
      <button class="modal-close"><i class="fas fa-times"></i></button>
    </div>
    <form method="post">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_pair">
      <input type="hidden" name="parrainage_id" id="pair-id" value="0">
      <div class="modal-body">
        <?php if ($memeSexe): ?>
          <div class="alert alert-info" style="margin-bottom:14px"><i class="fas fa-lock"></i>
            <div>Règle absolue active : seuls les parrains du même sexe que le filleul sont proposés.</div></div>
        <?php endif; ?>
        <div class="form-group">
          <label class="form-label">Filleul <span class="req">*</span></label>
          <select name="filleul_id" id="pair-filleul" class="form-select" required onchange="fillParrains()"></select>
          <span class="form-hint">Seuls les étudiants sans parrain sont proposés (et le filleul actuel).</span>
        </div>
        <div class="form-group">
          <label class="form-label">Parrain <span class="req">*</span></label>
          <select name="parrain_id" id="pair-parrain" class="form-select" required></select>
          <span class="form-hint">Les parrains sans filleul apparaissent en premier.</span>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost modal-close">Annuler</button>
        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
      </div>
    </form>
  </div>
</div>
<script>
const ANNUAIRE = <?= json_encode($annuaire, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const MEME_SEXE = <?= $memeSexe ? 'true' : 'false' ?>;

function pairOption(e) {
  return new Option(`${e.nom} — ${e.niv} ${e.fil}` + (e.niv !== 'L1' && e.nb ? ` (${e.nb} filleul(s))` : ''), e.id);
}
function openPair(id = 0, parrain = 0, filleul = 0) {
  document.getElementById('pair-title').textContent = id ? 'Modifier le parrainage' : 'Associer un parrain et un filleul';
  document.getElementById('pair-id').value = id;
  const sel = document.getElementById('pair-filleul');
  const libres = ANNUAIRE.filter(e => e.niv !== 'L3' && (!e.pid || e.id === filleul));
  // Un L2 n'est proposé comme filleul que s'il existe des L3 pour le parrainer
  const dispo = libres.filter(e => e.id === filleul || e.niv === 'L1' || ANNUAIRE.some(p => p.niv === 'L3'));
  sel.replaceChildren(new Option(dispo.length ? 'Choisir...' : 'Aucun étudiant sans parrain', ''), ...dispo.map(pairOption));
  sel.value = filleul || '';
  fillParrains(parrain);
}
function fillParrains(current) {
  const f = ANNUAIRE.find(e => e.id === Number(document.getElementById('pair-filleul').value));
  const sel = document.getElementById('pair-parrain');
  const dispo = !f ? [] : ANNUAIRE.filter(p =>
    p.niv === (f.niv === 'L1' ? 'L2' : 'L3') && (!MEME_SEXE || (p.sexe && p.sexe === f.sexe)));
  // Sans filleul d'abord, puis même filière que le filleul
  dispo.sort((a, b) => a.nb - b.nb || (b.fil === f.fil) - (a.fil === f.fil) || a.nom.localeCompare(b.nom));
  sel.replaceChildren(new Option(f ? 'Choisir...' : "Choisissez d'abord le filleul", ''), ...dispo.map(pairOption));
  if (current && dispo.some(p => p.id === current)) sel.value = current;
}
</script>
