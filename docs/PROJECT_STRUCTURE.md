# Project Folder Structure

```text
app/
├── Actions/Fortify/          # Registration and password reset operations
├── Concerns/                 # Shared validation rule sets
├── Livewire/Actions/         # Existing Livewire actions
├── Models/                   # Foundation Eloquent models
├── Providers/                # App and Fortify configuration
└── UserRole.php              # Type-safe role names
bootstrap/app.php             # Route/middleware aliases and exception behavior
config/
├── fortify.php
├── permission.php
└── wellpoint.php             # Display timezone and secure bootstrap inputs
database/
├── factories/                # Test-only model factories
├── migrations/               # Full PostgreSQL-oriented schema
└── seeders/                  # Roles, rules, settings; no production mock users
docs/                         # Architecture and delivery documents
lang/th.json                  # Thai UI catalogue
resources/
├── css/app.css               # Tailwind v4 brand theme
├── js/app.js
└── views/
    ├── components/           # Reusable app/auth components
    ├── flux/icon/            # Locally vendored Lucide icons
    ├── layouts/              # Responsive authenticated/auth shells
    ├── pages/auth/           # Fortify screens
    ├── pages/settings/       # Livewire v4 settings pages
    ├── dashboard.blade.php   # Honest Phase 1 status home
    └── welcome.blade.php     # Public project introduction
routes/
├── web.php
├── settings.php
└── console.php
tests/
├── Feature/Auth/             # Authentication contracts
├── Feature/Settings/         # Profile/security contracts
├── Feature/FoundationSchemaTest.php
└── Feature/RoleAuthorizationTest.php
```

Future module folders such as `Services`, `Policies`, `Jobs`, `Events`, `Listeners`, `Notifications` and additional Livewire pages will be created only when their phase adds real behavior. Empty placeholders are deliberately avoided.
