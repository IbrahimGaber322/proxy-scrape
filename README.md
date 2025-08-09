# ProxyScrape Technical Assessment

A full-stack web scraping service built with Laravel (PHP), Next.js (React), and Golang microservice.

## Architecture Overview

- **Backend**: Laravel API with MySQL database for storing scraped product data
- **Frontend**: Next.js React application for displaying products
- **Microservice**: Golang proxy management service for rotating proxies
- **Database**: MySQL for persistent product storage

## Project Structure

```
proxy-scrape/
├── backend/          # Laravel PHP application
├── frontend/         # Next.js React application
├── proxy-service/    # Golang microservice
├── docker-compose.yml
└── README.md
```

## Setup Instructions

### Prerequisites

- PHP 8.1+
- Node.js 18+
- Go 1.19+
- MySQL 8.0+
- Composer
- Docker (optional)

### Quick Start with Docker

1. Clone the repository
2. Run `docker-compose up -d`
3. Visit `http://localhost:3000` for the frontend
4. API available at `http://localhost:8000/api`

### Manual Setup

#### Backend (Laravel)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

#### Frontend (Next.js)

```bash
cd frontend
npm install
npm run dev
```

#### Proxy Service (Golang)

```bash
cd proxy-service
go mod init proxy-service
go run main.go
```

## API Endpoints

- `GET /api/products` - Retrieve all scraped products
- `POST /api/scrape` - Trigger manual scraping

## Features

- Web scraping with user-agent rotation
- Proxy management via Golang microservice
- Responsive product grid layout
- Auto-refresh every 30 seconds
- RESTful API design

## Design Decisions

1. **Laravel**: Chosen for robust API development and excellent ecosystem
2. **Next.js**: Provides SSR capabilities and excellent developer experience
3. **Golang**: Lightweight and efficient for proxy management microservice
4. **MySQL**: Reliable relational database for structured product data

## Development Notes

The scraping service targets eCommerce sites with proper rate limiting and user-agent rotation to avoid detection. The Golang microservice provides proxy rotation capabilities for enhanced scraping reliability.
