<?php $role = current_user()['role'] ?? ''; ?>
<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab === 'charges' ? 'active' : '' ?>" href="<?= e(url('/charges')) ?>">Cobranças</a></li>
    <?php if (in_array($role, ['admin', 'manager'], true)): ?>
    <li class="nav-item"><a class="nav-link <?= $tab === 'emails' ? 'active' : '' ?>" href="<?= e(url('/charges/emails')) ?>">Leitor de E-mails</a></li>
    <?php endif; ?>
</ul>
