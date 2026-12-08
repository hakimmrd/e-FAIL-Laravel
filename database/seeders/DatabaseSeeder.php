<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            [
                'name' => 'Test Pentadbir',
                'staff_no' => 'TESTADMIN',
                'email' => 'testadmin@efail.demo',
                'department' => 'Pentadbiran',
                'position' => 'Pentadbir Sistem',
                'role' => 'Pentadbir',
            ],
            [
                'name' => 'Test Pengguna',
                'staff_no' => 'TESTUSER',
                'email' => 'testuser@efail.demo',
                'department' => 'Bahagian Rekod',
                'position' => 'Pegawai',
                'role' => 'Pengguna',
            ],
            [
                'name' => 'Test Penyelaras',
                'staff_no' => 'TESTCOORD',
                'email' => 'testcoord@efail.demo',
                'department' => 'Bahagian Rekod',
                'position' => 'Penyelaras',
                'role' => 'Penyelaras',
            ],
        ];

        foreach ($users as $data) {
            User::updateOrCreate(
                ['staff_no' => $data['staff_no']],
                array_merge($data, [
                    'clearance_level' => 'Terbuka',
                    'is_active' => true,
                ])
            );
        }
    }
}
