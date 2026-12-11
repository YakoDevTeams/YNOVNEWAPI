<?php

namespace App\Models\Api\Ynov;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ArchiveOneci extends Model
{
    use HasFactory;

    protected $table = 'archive_onecis';

    protected $fillable = [
        'uin',
        'first_name',
        'gender',
        'birth_date',
        'father_first_name',
        'father_last_name',
        'father_birth_date',
        'father_birth_place',
        'mother_first_name',
        'mother_last_name',
        'mother_birth_date',
        'mother_birth_place',
        'residence_adr_1',
        'profession',
        'size',
        'nationality',
        'contact_phone',
        'id_card_issue_place',
        'id_card_number',
        'id_card_expiry_date',
        'birth_town',
        'birth_country',
        'id_card_issue_date',
        'last_name',
        'spouse_name',
        'residence_town',
        'father_uin',
        'mother_uin',
        'residence_adr_2',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'mother_birth_date' => 'date',
        'id_card_expiry_date' => 'date',
        'id_card_issue_date' => 'date',
        'size' => 'integer',
    ];
}
