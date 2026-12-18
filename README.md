# 📚 Library Information Management System

Book King is a library information management system for browsing books, tracking loans, and managing catalog and branch operations.

![Book King member dashboard on desktop](docs/images/bookking-desktop.webp)

*Desktop screenshot of the running member dashboard with fictional sample records.*

## 🚀 Features

### 👤 User Features
- **Sign Up / Sign In**: Create and manage your account.
- **Borrow Books**: Borrow available books from the catalog. Each book can be borrowed for up to **7 days**.
- **Return Books**: Ensure timely returns to avoid penalties or issues.
- **Profile Management**: Update your profile and change your profile picture.

### 🛠️ Admin Features
- **Manage Users**: View, update, and remove user accounts.
- **Manage Books**: Add, update, or remove books from the catalog.
- **Manage Branches**: Maintain multiple library branches within the system.
- **Manage Admins**: Add or remove other administrators.
- **View Catalog**: Access and review the complete list of books.
- **Manage Borrowers**: Track which users have borrowed which books and enforce return policies.

## 🏗️ Tech Stack

- **PHP**
- **HTML, CSS, Javascript**
- **MySQL**

## 📦 Installation

1. Clone the repository:

   ```bash
   git clone https://github.com/iamayham/BOOK-KING-LIMS.git
   ```

2. Configure a local MySQL or MariaDB database using [the environment variable examples](.env.example). Review the contents of `SQL/lims.sql` before importing into a clean test database; do not seed a production database with historical sample accounts.
3. Run `php -S 127.0.0.1:8000` from the checkout and open the local address. Configure mail before testing email verification or password reset.

## 📝 License
This project is licensed under the MIT License.

## 🤝 Contributing
Contributions are welcome! Please fork the repository and submit a pull request for any changes.
