<?php

// app/Models/Supplier.php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory;

   protected $fillable = [
    'code', 'short_name', 'name', 'short_letter', 'address', 'advance_amount', 'dob','telephone_no',
    'advance_created_date', 'profile_pic', 'nic_front', 'nic_back'
];


}

