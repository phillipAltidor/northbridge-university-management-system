<?php
// Northbridge project contacts; these numbers do not establish external telephone service.
return [
    'email_domain'=>getenv('NORTHBRIDGE_DEPARTMENT_EMAIL_DOMAIN') ?: 'northbridge.edu',
    'phone_prefix'=>'516-555-', 'phone_first'=>100, 'phone_last'=>199,
    // Preserve the separately approved pending demonstration Faculty office.
    'reserved_offices'=>['AD317'],
];
