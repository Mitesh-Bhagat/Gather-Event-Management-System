<?php
// Local XAMPP recovery for an existing Gather database. Keep out of Git.
return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'user' => 'root',
    'password' => '', // MySQL password, not the admin login password
    'timezone' => 'Asia/Kolkata',
    'admin' => 'Admin123',
    // Existing installations read the password hash from admin_credentials.
    // No bootstrap password is supplied for a new, empty database.
    'hash' => null,
];
