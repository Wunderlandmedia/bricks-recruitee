# Bricks Recruitee

A WordPress plugin that integrates [Recruitee](https://recruitee.com/) ATS with [Bricks Builder](https://bricksbuilder.io/) to create a fully functional job board.

## Screenshots

| Settings Page | Action Logs |
|---|---|
| ![Settings](public/screenshot-1.png) | ![Action Logs](public/screenshot-2.png) |

## Features

- Syncs job postings from Recruitee into WordPress as a custom `job` post type
- Handles candidate applications through Bricks Builder forms
- Supports CV, cover letter, and additional file uploads to Recruitee
- Automatic job synchronization via WordPress cron
- Department/position taxonomy management
- Built-in action logging for debugging
- Configurable form field mappings via admin settings

## Requirements

- PHP 7.4+
- WordPress 5.6+
- [Bricks Builder](https://bricksbuilder.io/)
- [Advanced Custom Fields (ACF)](https://www.advancedcustomfields.com/)
- A [Recruitee](https://recruitee.com/) account with API access

## Installation

1. Download or clone this repository into `wp-content/plugins/bricks-recruitee/`
2. Run `composer install` in the plugin directory
3. Activate the plugin in WordPress admin

## Configuration

1. Go to **Bricks Recruitee** in the WordPress admin menu
2. Enter your Recruitee API credentials:
   - **API Key** - from your Recruitee account settings
   - **Company ID** - your Recruitee company identifier
   - **Subdomain** - your Recruitee subdomain (e.g., `yourcompany` for `yourcompany.recruitee.com`)
3. Configure **Bricks Form Settings**:
   - Set your Bricks form element ID
   - Map your form field IDs for CV upload, cover letter, name, email, phone, and extra files
   - Set the success redirect URL
4. Optionally enable **Cron Job** for automatic synchronization

## Included Templates

The `acf-bricks-templates/` folder contains ready-to-import files to get you started quickly:

- **`acf-export-2026-02-20.json`** — ACF export including:
  - `job` custom post type
  - `position` custom taxonomy
  - Custom fields: Job ID, Job City, Job State, Remote Position, Anforderungen (Requirements)
- **`template-job-2026-02-20.json`** — Bricks Builder single template for the job detail page, featuring a hero section with title/location/position, post content, and an application form

### Importing

1. **ACF fields & post types:** Go to **ACF > Tools > Import**, select `acf-export-2026-02-20.json`, and import.
2. **Bricks template:** Go to **Bricks > Templates**, click **Import**, and upload `template-job-2026-02-20.json`. Then assign it as the single template for the `job` post type under **Bricks > Settings > Templates**.

## How It Works

1. Jobs are fetched from the Recruitee API and created as WordPress posts (`job` post type)
2. Departments are mapped to a `position` taxonomy
3. Job metadata (location, remote status) is stored via ACF fields
4. When a visitor submits the Bricks application form, the plugin creates a candidate in Recruitee and uploads any attached files

## License

[MIT](LICENSE)
