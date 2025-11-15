<?php

namespace App;

enum Roles
{
    const SUPER_ADMIN = 'Super Admin';
    const ADMIN = 'Admin';
    const OWNER = 'Owner';
    const MANAGER = 'Manager';
    const STAFF = 'Staff';
    const RECEPTIONIST = 'Receptionist';
    const IT_SUPPORT = 'IT Support';
    const CUSTOMER = 'Customer';
    const GUEST = 'Guest';
}
