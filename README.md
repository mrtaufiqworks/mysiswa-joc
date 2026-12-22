# MySISWA@JoC

Student job-on-campus management system.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

Staff create campus job programmes, students apply for them, and the system handles appointment letters, clock-in and clock-out, working hours and allowance claims. Administrators approve accounts and attendance and export reports.

## Features

- Staff registration with admin approval
- Programme requests with posters, student selection and Excel export
- Student applications, offers and generated DOCX/PDF documents
- Clock-in and clock-out attendance, working-hour reports and claims
- Admin statistics, bulk letter download and announcements
- AES-256 encryption of email, phone, identity card and bank account numbers in the database

## Tech stack

| Layer | Technology |
|---|---|
| Backend | PHP 8 with Composer packages |
| Documents | PhpWord, PhpSpreadsheet, Dompdf, TCPDF |
| Email | PHPMailer |
| Database | MySQL / MariaDB |

## Project structure

```
admin/          admin panel, statistics and exports
applications/   student applications and documents
requests/       staff programme requests
student/        allowance claims
includes/       configuration, encryption, security
database/       table structure, no data
templates/      sample letter templates
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_jocupnm
```

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Run `composer install` in the project folder. You need Composer.
3. Run `zz_setup.bat`. It creates the `zz_jocupnm` database, new local keys and the demo accounts.
4. Open <http://localhost/zz_jocupnm/>.

## Demo accounts

These work only on your local copy.

| Role | Login | Password |
|---|---|---|
| Admin | `admin_demo` | `Demo-JoC-2027!` |
| Staff | `staf_demo` | `Demo-JoC-2027!` |
| Student | `pelajar_demo` | `Demo-JoC-2027!` |

The letter templates, forms and logo are samples, not official documents.

## Author

Muhammad Taufiq bin Rosdan
