<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = ['name', 'permissions'];

    protected $casts = [
        'permissions' => 'array',
    ];

    public static function resourceOptions(): array
    {
        return [
            'dashboard' => 'Dashboard',
            'clients' => 'Clients',
            'proposals' => 'Proposals',
            'hosting' => 'Hosting',
            'invoices' => 'Invoices',
            'categories' => 'Categories',
            'services' => 'Services',
            'scope_items' => 'Scope Items',
            'screenah' => 'Screenah',
            'prospects' => 'Prospects',
            'email_templates' => 'Email Templates',
            'bug_reports' => 'Bug Reports',
            'users' => 'Users',
            'settings' => 'Settings',
            'server_logs' => 'Server Logs',
        ];
    }

    public function hasPermission(string $resource): bool
    {
        return in_array($resource, $this->permissions ?? []);
    }
}
