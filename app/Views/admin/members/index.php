<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<div class="card card-outline card-primary">
    <div class="card-header d-flex align-items-center">
        <h3 class="card-title"><i class="fas fa-users mr-2"></i>Membres</h3>
        <div class="ml-auto d-flex align-items-center">
            <div class="dropdown mr-2">
                <button type="button" class="btn btn-secondary btn-sm dropdown-toggle" id="statusFilterBtn" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-filter mr-1"></i> <span id="statusFilterLabel">Actifs</span>
                </button>
                <div class="dropdown-menu dropdown-menu-right" aria-labelledby="statusFilterBtn">
                    <a class="dropdown-item status-filter active" href="#" data-filter="active">Actifs</a>
                    <a class="dropdown-item status-filter" href="#" data-filter="inactive">Inactifs</a>
                    <a class="dropdown-item status-filter" href="#" data-filter="all">Tous</a>
                </div>
            </div>
            <a href="<?= base_url('admin/members/export') ?>" class="btn btn-success btn-sm mr-2">
                <i class="fas fa-file-export mr-1"></i> Exporter
            </a>
            <a href="<?= base_url('admin/members/login-status') ?>" class="btn btn-info btn-sm mr-2">
                <i class="fas fa-key mr-1"></i> Statut connexion
            </a>
            <a href="<?= base_url('admin/members/create') ?>" class="btn btn-primary btn-sm">
                <i class="fas fa-plus mr-1"></i> Nouveau membre
            </a>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="membersTable" class="table table-bordered table-hover table-striped">
                <thead class="thead-rbcd">
                    <tr>
                        <th style="width:40px"></th>
                        <th>Nom</th>
                        <th class="text-center no-sort" style="width:30px">&nbsp;</th>
                        <th class="text-center no-sort" style="width:20px"></th>
                        <th class="text-center no-sort" style="width:100px">Licence&nbsp;FRBB</th>
                        <th class="text-center">Comité</th>
                        <th class="text-center">Statut</th>
                        <th class="text-center no-sort">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($members as $m): ?>
                    <tr id="row-<?= $m->id ?>">
                        <!-- Photo -->
                        <td class="text-center p-1 align-middle">
                            <?php if ($m->photo): ?>
                                <img src="<?= base_url('uploads/members/' . $m->photo) ?>"
                                    alt="" class="img-circle member-photo-thumb" style="width:32px;height:32px;object-fit:cover;">
                            <?php else: ?>
                                <span class="text-muted"><i class="fas fa-user-circle fa-lg"></i></span>
                            <?php endif; ?>
                        </td>
                        <!-- Nom -->
                        <td>
                            <strong><?= esc($m->last_name) ?></strong> <?= esc($m->first_name) ?>
                            <?php if ($m->is_federated && $m->frbb_license): ?>
                            <?php endif; ?>
                        </td>
                        <!-- Genre -->
                        <td class="text-center">
                            <span class="badge <?= $m->gender === 'F' ? 'badge-pink' : 'badge-info' ?>">
                                <?= $m->gender ?>
                            </span>
                        </td>
                        <!-- Logo FRBB -->
                        <td class="text-center p-0" style="width:20px;vertical-align:middle;">
                            <?php if ($m->is_federated): ?>
                                <img src="<?= base_url('assets/images/frbb_kbbb_logo_100.png') ?>"
                                     style="height:24px;width:auto;" title="Fédéré FRBB">
                            <?php endif; ?>
                        </td>
                        <!-- Licence -->
                        <td class="text-center"><?= $m->frbb_license ? esc($m->frbb_license) : '<span class="text-muted">—</span>' ?></td>
                        <!-- Comité -->
                        <td class="text-center">
                            <?php if (isset($committeeMap[$m->id])): ?>
                                <i class="fas fa-star text-warning mr-1" title="Membre du comité"></i>
                                <small class="text-muted"><?= esc($committeeMap[$m->id]) ?></small>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <!-- Statut -->
                        <td class="text-center">
                            <span id="badge-<?= $m->id ?>"
                                  class="badge <?= $m->is_active ? 'badge-success' : 'badge-danger' ?> btn-toggle tt-rbcd"
                                  role="button" style="cursor:pointer"
                                  data-id="<?= $m->id ?>"
                                  data-active="<?= $m->is_active ?>"
                                  data-name="<?= esc($m->last_name . ' ' . $m->first_name) ?>"
                                  data-toggle="tooltip" data-placement="top"
                                  title="<?= $m->is_active ? 'Désactiver' : 'Activer' ?><br><?= esc($m->last_name . ' ' . $m->first_name) ?>">
                                <?= $m->is_active ? 'Actif' : 'Inactif' ?>
                            </span>
                        </td>
                        <!-- Actions -->
                        <td class="text-center">
                            <a href="<?= base_url('admin/members/' . $m->id . '/edit') ?>" class="btn btn-xs btn-warning tt-rbcd"
                               data-toggle="tooltip" data-placement="top"
                               title="Modifier<br> <?= esc($m->last_name . ' ' . $m->first_name) ?>">
                                <i class="fas fa-edit"></i>
                            </a>
<button type="button" class="btn btn-xs btn-danger btn-delete tt-rbcd"
                                data-id="<?= $m->id ?>"
                                data-name="<?= esc($m->first_name . ' ' . $m->last_name) ?>"
                                data-toggle="tooltip" data-placement="top"
                                title="Supprimer <br><?= esc($m->last_name . ' ' . $m->first_name) ?>">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<form id="deleteForm" method="post" action="">
    <?= csrf_field() ?>
</form>

<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<style>
.badge-pink { background-color: #e83e8c; color: #fff; }
</style>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$(function() {
    const tooltipOpts = {
        html:     true,
        template: '<div class="tooltip tooltip-rbcd" role="tooltip"><div class="arrow"></div><div class="tooltip-inner"></div></div>',
    };
    let statusFilter = 'active';
    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'membersTable' || statusFilter === 'all') return true;
        const active = Number($(settings.aoData[dataIndex].nTr).find('.btn-toggle').data('active')) === 1;
        return statusFilter === 'active' ? active : !active;
    });

    const table = $('#membersTable').DataTable({
        pageLength: 50,
        order: [[1, 'asc']],
        columnDefs: [
            { orderable: false, targets: [0, 2, 3, 4, 7] }
        ]
    });
    $('.tt-rbcd').tooltip(tooltipOpts);
    table.on('draw.dt', function() {
        $('.tt-rbcd').tooltip('dispose').tooltip(tooltipOpts);
    });

    $('.status-filter').on('click', function(e) {
        e.preventDefault();
        statusFilter = $(this).data('filter');
        $('.status-filter').removeClass('active');
        $(this).addClass('active');
        $('#statusFilterLabel').text($(this).text());
        table.draw();
    });

    $(document).on('click', '.btn-toggle', function() {
        const id     = $(this).data('id');
        const active = $(this).data('active');
        const name   = $(this).data('name');
        Swal.fire({
            title: 'Confirmer',
            text: `Voulez-vous ${active ? 'désactiver' : 'activer'} ce membre ?`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Oui',
            cancelButtonText: 'Annuler',
            confirmButtonColor: active ? '#e5a54b' : '#28a745',
        }).then(result => {
            if (!result.isConfirmed) return;
            $.post(`<?= base_url('admin/members/') ?>${id}/toggle`, {
                '<?= csrf_token() ?>': '<?= csrf_hash() ?>'
            }).done(function(res) {
                if (res.success) {
                    const badge = $(`#badge-${id}`);
                    if (res.is_active) {
                        badge.removeClass('badge-danger').addClass('badge-success')
                             .text('Actif')
                             .attr('data-original-title', 'Désactiver ' + name)
                             .data('active', 1);
                    } else {
                        badge.removeClass('badge-success').addClass('badge-danger')
                             .text('Inactif')
                             .attr('data-original-title', 'Activer ' + name)
                             .data('active', 0);
                    }
                    Swal.fire({ icon: 'success', title: res.message, timer: 1500, showConfirmButton: false });
                } else {
                    Swal.fire({ icon: 'error', title: res.message });
                }
            });
        });
    });

    $(document).on('click', '.btn-delete', function() {
        const id   = $(this).data('id');
        const name = $(this).data('name');
        Swal.fire({
            title: 'Supprimer ?',
            html: `Confirmer la suppression de <strong>${name}</strong> ?<br><small class="text-muted">Cette action est irréversible.</small>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Supprimer',
            cancelButtonText: 'Annuler',
            confirmButtonColor: '#dc3545',
        }).then(result => {
            if (!result.isConfirmed) return;
            $('#deleteForm').attr('action', `<?= base_url('admin/members/') ?>${id}/delete`).submit();
        });
    });
});
</script>
<?= $this->endSection() ?>
