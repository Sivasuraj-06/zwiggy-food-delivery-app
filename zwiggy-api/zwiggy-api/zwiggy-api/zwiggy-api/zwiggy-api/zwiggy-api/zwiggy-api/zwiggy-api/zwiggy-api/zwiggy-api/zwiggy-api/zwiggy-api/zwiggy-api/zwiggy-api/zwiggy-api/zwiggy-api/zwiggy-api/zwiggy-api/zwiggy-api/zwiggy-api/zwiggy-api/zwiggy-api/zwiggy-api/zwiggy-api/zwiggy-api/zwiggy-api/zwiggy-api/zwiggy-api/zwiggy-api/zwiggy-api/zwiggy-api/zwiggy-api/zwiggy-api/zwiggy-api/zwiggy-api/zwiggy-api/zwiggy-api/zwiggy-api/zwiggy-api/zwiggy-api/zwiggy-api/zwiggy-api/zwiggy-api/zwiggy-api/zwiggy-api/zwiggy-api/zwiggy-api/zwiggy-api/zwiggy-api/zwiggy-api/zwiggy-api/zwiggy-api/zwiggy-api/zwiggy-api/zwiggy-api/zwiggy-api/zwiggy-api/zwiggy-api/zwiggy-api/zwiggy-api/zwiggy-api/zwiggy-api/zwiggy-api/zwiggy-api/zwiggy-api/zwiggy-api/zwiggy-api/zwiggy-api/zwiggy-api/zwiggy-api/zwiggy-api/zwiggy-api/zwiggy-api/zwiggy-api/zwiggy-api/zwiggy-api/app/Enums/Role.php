<?php

namespace App\Enums;

enum Role: string
{
    case Customer = 'customer';
    case Owner = 'owner';
    case Delivery = 'delivery';
    case Admin = 'admin';
}
