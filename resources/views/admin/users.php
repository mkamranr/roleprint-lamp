<div class="page-head"><div><h1>Users</h1></div></div>
<?php $current = 'admin/users'; include __DIR__ . '/_nav.php'; ?>
<form class="row mb-3" method="get" action="<?= url('admin/users') ?>"><input class="input" name="q" value="<?= e($q) ?>" placeholder="Search name or email" aria-label="Search users" style="max-width:320px"><button class="btn btn-secondary" type="submit">Search</button></form>
<div class="card flush"><div class="table-wrap"><table class="table">
<thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Resumes</th><th>Joined</th><th>Last login</th><th>Status</th></tr></thead>
<tbody>
<?php foreach ($users as $u): ?><tr>
    <td><?= (int) $u['id'] ?></td><td><?= e($u['name']) ?></td><td><?= e($u['email']) ?></td><td><?= e($u['role']) ?></td><td><?= (int) $u['resumes'] ?></td>
    <td class="nowrap"><?= e(substr($u['created_at'], 0, 10)) ?></td><td class="nowrap"><?= $u['last_login_at'] ? e(time_ago($u['last_login_at'])) : '—' ?></td>
    <td><?php if ((int) $u['id'] === \App\Core\Auth::id()): ?><span class="badge">You</span><?php else: ?>
        <form method="post" action="<?= url("admin/users/{$u['id']}/status") ?>" class="row" data-confirm="<?= $u['status'] === 'active' ? 'Suspend this user? They will be signed out.' : 'Reactivate this user?' ?>"><?= csrf_field() ?>
            <span class="badge <?= $u['status'] === 'active' ? 'badge-success' : 'badge-danger' ?>"><?= e($u['status']) ?></span>
            <input type="hidden" name="status" value="<?= $u['status'] === 'active' ? 'suspended' : 'active' ?>"><button class="btn btn-ghost btn-sm" type="submit"><?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button></form>
    <?php endif ?></td>
</tr><?php endforeach ?>
</tbody></table></div></div>
<div class="row mt-2"><?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/users', ['page' => $page - 1, 'q' => $q]) ?>">Previous</a><?php endif ?><?php if (count($users) === 50): ?><a class="btn btn-ghost btn-sm" href="<?= url('admin/users', ['page' => $page + 1, 'q' => $q]) ?>">Next</a><?php endif ?></div>
