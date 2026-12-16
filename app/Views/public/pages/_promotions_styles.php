<style>
/* ── Accordéon RBCD ── */
.accordion-theme-colored1 .accordion-button:not(.collapsed) { background-color: #84252B; color: #fff; }
.accordion-theme-colored1 .accordion-button:not(.collapsed)::after { filter: brightness(10); }
.accordion-theme-colored1 .accordion-button:focus { box-shadow: 0 0 0 .2rem rgba(132,37,43,.25); }
.accordion-item { border: 1px solid rgba(0,0,0,.1); margin-bottom: 6px; border-radius: 4px !important; overflow: hidden; }
.sr-count { font-size: .8rem; font-weight: 400; opacity: .75; }

/* ── Liste (même présentation que les résultats sportifs) ── */
.sr-list { list-style: none; margin: 0; padding: 0; }
.sr-item { display: flex; align-items: center; gap: 14px; padding: 14px 20px; border-bottom: 1px solid #f0f0f0; transition: background .15s; }
.sr-item:last-child { border-bottom: none; }
.sr-item-group-end:not(:last-child) { border-bottom: 2px solid #adb5bd; }
.sr-item:hover { background: #fafafa; }
.sr-photo {
    flex-shrink: 0; width: 56px; height: 56px; border-radius: 50%; border: 1px solid #84252B;
    overflow: hidden; background: #f0f0f0; display: flex; align-items: center; justify-content: center;
    color: #bbb; font-size: 1.4rem;
}
.sr-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
a.sr-photo { text-decoration: none; transition: opacity .15s; }
a.sr-photo:hover { opacity: .8; }
.sr-type-col { flex-shrink: 0; width: 30px; text-align: center; }
.sr-info { flex: 1; min-width: 0; }
.sr-title { font-weight: 700; color: #333; font-size: .95rem; text-decoration: underline; margin-bottom: 4px; }
.sr-winner { font-size: .85rem; color: #555; }
.sr-date-col { flex-shrink: 0; min-width: 170px; font-size: .8rem; color: #555; }
.sr-date-label { display: block; font-weight: 600; margin-bottom: 2px; }
.sr-date-value { display: block; }
.promo-cat-col { min-width: 210px; }
.promo-cat-col small { color: #888; }
.promo-arrow { color: #84252B; margin: 0 4px; }

/* Petits carrés : type de changement */
.promo-square {
    display: inline-flex; align-items: center; justify-content: center;
    width: 26px; height: 26px; border-radius: 4px; color: #fff; font-size: .85rem;
}
.promo-square-promotion        { background: #28a745; }
.promo-square-retrogradation       { background: #dc3545; }
.promo-square-reclassement { background: #1e88e5; }

/* Lien archives */
.btn-sr-archives {
    display: inline-block; border: 1px solid #84252B; color: #84252B; border-radius: 4px;
    padding: 8px 24px; font-size: .88rem; font-weight: 600; text-decoration: none; transition: background .2s, color .2s;
}
.btn-sr-archives:hover { background: #84252B; color: #fff; }

/* Légende */
.sr-legend-item { font-size: .82rem; color: #555; display: inline-flex; align-items: center; }
.sr-legend-item .promo-square { width: 20px; height: 20px; font-size: .7rem; }
.sr-legend-sep  { color: #ccc; margin: 0 10px; }

@media (max-width: 575px) {
    .sr-item { flex-wrap: wrap; align-items: flex-start; gap: 8px 10px; padding: 12px 14px; }
    .sr-photo    { order: 1; align-self: center; }
    .sr-type-col { order: 2; align-self: center; }
    .sr-info     { order: 3; }
    .sr-date-col { order: 4; width: 100%; min-width: 0; padding-left: 106px; font-size: .75rem; }
}
</style>
