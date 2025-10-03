# SRAY WP Cloner

Professional WordPress migration and cloning solution with modular architecture.

## 🚀 Features

### ✅ Implemented
- **Modular Architecture**: Clean, scalable, and maintainable code structure
- **Database Export**: Full database export with compression support
- **Database Import**: Complete import with URL replacement and data validation
- **Search & Replace**: Smart handling of serialized data and URLs
- **Backup System**: Automatic backup before critical operations
- **REST API**: Secure API endpoints for remote operations
- **Service Container**: Dependency injection for better code organization
- **Logging System**: Comprehensive logging for debugging and monitoring
- **Drag & Drop**: File upload with drag and drop support
- **Progress Indicators**: Visual feedback for long operations

### ⏳ In Development
- **File Sync**: Synchronize files and media between installations
- **Remote Connection**: Connect and sync with remote WordPress installations
- **Scheduled Backups**: Automated backup scheduling
- **Advanced Search/Replace**: Regex support and preview

## 📁 Project Structure

```
sray-wp-cloner/
├── sray-wp-cloner.php          # Main plugin file
├── composer.json                # Composer configuration
├── core/                        # Core functionality
│   ├── Plugin.php              # Main plugin class
│   ├── Container.php           # Service container
│   ├── ModuleManager.php       # Module management
│   ├── BaseModule.php          # Base module class
│   ├── ModuleInterface.php     # Module interface
│   └── Logger.php              # Logging system
├── app/                        # Application layer
│   ├── Controllers/            # Admin controllers
│   ├── Models/                 # Data models
│   └── Views/                  # Admin views
├── modules/                    # Plugin modules
│   ├── DatabaseSync/          # Database sync module
│   ├── FileSync/              # File sync module
│   └── RemoteConnection/      # Remote connection module
├── assets/                    # Public assets
│   ├── css/                   # Stylesheets
│   └── js/                    # JavaScript files
├── storage/                   # Storage directory
│   └── logs/                  # Log files
├── languages/                 # Translation files
└── tests/                     # Unit tests
```

## 🛠️ Installation

1. **Clone the repository** into your WordPress plugins directory:
   ```bash
   cd wp-content/plugins/
   git clone https://github.com/yourusername/sray-wp-cloner.git
   ```

2. **Install dependencies** using Composer:
   ```bash
   cd sray-wp-cloner
   composer install
   ```

3. **Activate the plugin** from the WordPress admin panel.

## 📦 Requirements

- PHP >= 7.4
- WordPress >= 5.8
- Composer for dependency management

## 🔧 Configuration

After activation, navigate to **WP Cloner** in your WordPress admin menu to configure the plugin.

### API Authentication

The plugin uses API keys for secure remote connections. Generate your API key from the settings page.

## 🧩 Extending the Plugin

### Creating a New Module

1. Create a new directory in `/modules/YourModuleName/`
2. Create a module class extending `BaseModule`:

```php
<?php
namespace SrayWpCloner\Modules\YourModuleName;

use SrayWpCloner\Core\BaseModule;

class YourModuleNameModule extends BaseModule {
    protected $name = 'Your Module Name';
    protected $version = '1.0.0';
    protected $description = 'Module description';
    
    public function register(): void {
        // Register module services
    }
    
    public function boot(): void {
        // Initialize module
    }
}
```

3. Register your module in the main plugin file or via hooks.

## 🔐 Security

- All API endpoints require authentication
- CSRF protection on all forms
- Input validation and sanitization
- Secure file handling
- Protected log directory

## 📝 Logging

Logs are stored in `/storage/logs/` and are automatically rotated after 30 days.

Access logs programmatically:
```php
$logger = sray_wp_cloner()->getContainer()->get('logger');
$logger->info('Your message', ['context' => 'data']);
```

## 🧪 Testing

Run PHPUnit tests:
```bash
composer test
```

Run PHP CodeSniffer:
```bash
composer phpcs
```

## 📄 License

GPL v2 or later

## 👤 Author

Your Name - [your@email.com](mailto:your@email.com)

## 🤝 Contributing

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit your changes (`git commit -m 'Add some AmazingFeature'`)
4. Push to the branch (`git push origin feature/AmazingFeature`)
5. Open a Pull Request

## 📚 Documentation

For detailed documentation, visit [docs.yourwebsite.com](https://docs.yourwebsite.com)

## 💬 Support

For support, email [support@yourwebsite.com](mailto:support@yourwebsite.com) or open an issue on GitHub.
