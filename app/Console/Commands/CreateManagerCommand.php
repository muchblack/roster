<?php

namespace App\Console\Commands;

use App\Models\Employee;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateManagerCommand extends Command
{
    protected $signature = 'employees:create-manager
        {--name=Default Manager : 管理者姓名}
        {--email=manager@example.com : 管理者 Email}
        {--password=password : 管理者密碼}';

    protected $description = '建立（或更新為）預設管理職帳號';

    public function handle(): int
    {
        $data = [
            'name' => $this->option('name'),
            'email' => $this->option('email'),
            'password' => $this->option('password'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $employee = Employee::query()->updateOrCreate(
            ['email' => $data['email']],
            [
                'name' => $data['name'],
                'password' => $data['password'],
                'employee_type' => 'manager',
            ],
        );

        $this->info("管理職帳號已就緒：{$employee->email}");

        if ($data['password'] === 'password') {
            $this->warn('使用預設密碼，正式環境請以 --password 指定強密碼。');
        }

        return self::SUCCESS;
    }
}
