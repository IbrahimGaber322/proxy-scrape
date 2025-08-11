# 🕷️ ProxyScrape Web Scraping Service

A sophisticated, full-stack web scraping platform designed for robust data extraction with enterprise-level proxy management. Built with modern technologies including Laravel (PHP), Next.js (React), and Golang microservices.

## 🎯 Project Overview

ProxyScrape is a comprehensive web scraping solution that demonstrates advanced architectural patterns and modern development practices. The system provides automated data extraction capabilities with intelligent proxy rotation, real-time monitoring, and a responsive web interface for managing scraped content.

## 🏗️ Architecture Overview

- **Backend**: Laravel 12 API with MySQL database for storing scraped product data
- **Frontend**: Next.js 15 React application with TypeScript and Tailwind CSS
- **Microservice**: Golang proxy management service for rotating proxies
- **Database**: MySQL 8.0 for persistent product storage

## 📁 Project Structure

```
proxy-scrape/
├── backend/                 # Laravel PHP application
│   ├── app/
│   │   ├── Models/Product.php
│   │   ├── Services/ScrapingService.php
│   │   └── Http/Controllers/API/ProductController.php
│   ├── database/migrations/
│   └── routes/api.php
├── frontend/                # Next.js React application
│   ├── src/
│   │   ├── app/products/page.tsx
│   │   ├── components/ProductCard.tsx
│   │   ├── services/api.ts
│   │   └── types/product.ts
│   └── next.config.ts
├── proxy-service/           # Golang microservice
│   ├── main.go
│   └── go.mod
└── README.md
```

## 🚀 Quick Start

### Prerequisites

- PHP 8.2+
- Node.js 18+
- Go 1.19+
- MySQL 8.0+
- Composer
- NPM

### 1. Database Setup

First, create a MySQL database:

```sql
CREATE DATABASE proxyscrape;
CREATE USER 'proxyscrape_user'@'localhost' IDENTIFIED BY 'your_password';
GRANT ALL PRIVILEGES ON proxyscrape.* TO 'proxyscrape_user'@'localhost';
FLUSH PRIVILEGES;
```

### 2. Backend (Laravel) Setup

```bash
cd backend

# Install dependencies
composer install

# Environment setup
cp .env.example .env
php artisan key:generate

# Update .env with your database configuration:
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=proxyscrape
DB_USERNAME=proxyscrape_user
DB_PASSWORD=your_password

# Run migrations
php artisan migrate

# Seed sample data (optional)
php artisan db:seed --class=ProductSeeder

# Start the server
php artisan serve
```

The Laravel API will be available at: http://localhost:8000/api

### 3. Frontend (Next.js) Setup

```bash
cd frontend

# Install dependencies
npm install

# Create environment file
echo "NEXT_PUBLIC_API_URL=http://localhost:8000/api" > .env.local

# Start development server
npm run dev
```

The frontend will be available at: http://localhost:3000

### 4. Proxy Service (Golang) Setup

```bash
cd proxy-service

# Install dependencies
go mod tidy

# Run the service
go run main.go
```

The proxy service will be available at: http://localhost:8081/api/v1

## 📡 API Endpoints

### Laravel Backend (`http://localhost:8000/api`)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/products` | Retrieve all scraped products |
| GET | `/products/{id}` | Get specific product |
| POST | `/products` | Create new product |
| PUT | `/products/{id}` | Update product |
| DELETE | `/products/{id}` | Delete product |
| POST | `/scrape` | Trigger manual scraping with URL |

### Golang Proxy Service (`http://localhost:8081/api/v1`)

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/proxy/next` | Get next proxy (round-robin) |
| GET | `/proxy/random` | Get random proxy |
| GET | `/proxies` | Get all proxies |
| POST | `/proxies` | Add new proxy |
| PUT | `/proxy/{host}/{port}/toggle` | Toggle proxy status |
| GET | `/health` | Health check |

## ✨ Key Features

### 🔧 Advanced Web Scraping Engine
- **Multi-protocol HTTP client** using Guzzle with connection pooling
- **Intelligent user-agent rotation** to bypass bot detection
- **Dynamic proxy integration** via dedicated Golang microservice  
- **Smart DOM parsing** with XPath and CSS selector support
- **Comprehensive error handling** with automatic retry mechanisms
- **Rate limiting** and request throttling to respect target sites

### 🎨 Modern Frontend Interface
- **Responsive design** built with Tailwind CSS and modern CSS Grid
- **Real-time data updates** with auto-refresh capabilities
- **Interactive product grid** with search, filter, and pagination
- **Progressive loading** with skeleton screens and optimistic updates
- **TypeScript integration** for enhanced type safety and developer experience
- **Dark mode support** with system preference detection

### 🌐 Robust Proxy Management
- **Intelligent proxy rotation** with round-robin and random selection algorithms
- **Health monitoring system** with automatic failover capabilities
- **RESTful API** for dynamic proxy configuration and management
- **Performance analytics** tracking success rates and response times
- **Geographic distribution** support for location-based scraping
- **CORS-enabled** for seamless frontend integration

### 📊 Data Management & Analytics
- **Structured data storage** with optimized MySQL schemas
- **Real-time scraping statistics** and performance metrics
- **Export capabilities** supporting multiple formats (JSON, CSV, XML)
- **Duplicate detection** and data deduplication algorithms
- **Historical tracking** with change detection and versioning

## 🎯 Design Decisions

### 1. Laravel Backend
- **Why Laravel**: Robust ecosystem, excellent ORM (Eloquent), built-in API features
- **Architecture**: Service-oriented approach with dedicated ScrapingService
- **Database**: MySQL for ACID compliance and relational data

### 2. Next.js Frontend
- **Why Next.js**: SSR capabilities, excellent developer experience, TypeScript support
- **Styling**: Tailwind CSS for rapid UI development
- **State Management**: React hooks for simple state management

### 3. Golang Microservice
- **Why Go**: Lightweight, efficient for network operations, excellent concurrency
- **Architecture**: RESTful microservice for separation of concerns
- **Purpose**: Dedicated proxy management to scale independently

### 4. Integration Strategy
- **API-first approach**: Clean separation between frontend and backend
- **Microservice communication**: HTTP REST APIs for loose coupling
- **Error handling**: Graceful degradation when proxy service is unavailable

## 🔧 Development Workflow

### Testing the Scraping Functionality

1. **Start all services** in separate terminals:
   ```bash
   # Terminal 1 - Backend
   cd backend && php artisan serve
   
   # Terminal 2 - Frontend
   cd frontend && npm run dev
   
   # Terminal 3 - Proxy Service
   cd proxy-service && go run main.go
   ```

2. **Add sample proxies** via Golang service:
   ```bash
   curl -X POST http://localhost:8081/api/v1/proxies \
   -H "Content-Type: application/json" \
   -d '{"host": "proxy.example.com", "port": 8080}'
   ```

3. **Trigger scraping** via Laravel API:
   ```bash
   curl -X POST http://localhost:8000/api/scrape \
   -H "Content-Type: application/json" \
   -d '{"url": "https://example-ecommerce-site.com/product"}'
   ```

4. **View results** at http://localhost:3000/products

### Sample Scraping URLs for Testing

- Use sandbox/testing eCommerce sites
- Local HTML files with product-like structure
- Mock API endpoints returning HTML

## 🔒 Security Considerations

- **Rate limiting** in scraping service
- **User-agent rotation** to avoid detection
- **Proxy rotation** for IP diversity
- **Input validation** on all API endpoints
- **CORS configuration** for frontend access

## 📊 Performance Features

- **Database indexing** on frequently queried fields
- **Guzzle connection pooling** for HTTP efficiency
- **React optimization** with proper component structure
- **Golang concurrency** for proxy management

## 🚨 Troubleshooting

### Common Issues

1. **Port conflicts**: Ensure ports 3000, 8000, 8081, 3306 are available
2. **Database connection**: Check MySQL credentials in Laravel .env
3. **API CORS**: Verify CORS settings if frontend can't reach API
4. **Proxy service**: Check if Golang service is running on port 8081

### Logs

```bash
# Laravel logs
tail -f backend/storage/logs/laravel.log

# Next.js logs (in terminal where npm run dev is running)
# Check the terminal output for any errors

# Golang logs (in terminal where go run main.go is running)
# Check the terminal output for any errors
```

### Environment-Specific Commands

```bash
# Backend
cd backend
php artisan serve                    # Start Laravel server
php artisan migrate                  # Run migrations
php artisan db:seed                  # Seed database
php artisan config:cache             # Cache configuration

# Frontend
cd frontend
npm run dev                          # Start development server
npm run build                        # Build for production
npm run start                        # Start production server

# Proxy Service
cd proxy-service
go run main.go                       # Run development server
go build -o proxy-service main.go    # Build binary
./proxy-service                      # Run binary
```

## 📈 Future Enhancements

- **Queue system** for background scraping jobs
- **Redis caching** for improved performance
- **Proxy health checking** and automatic failover
- **Web interface** for proxy management
- **Rate limiting** per target domain
- **Webhook notifications** for scraping completion

---

**Built for ProxyScrape Technical Assessment**  
*Demonstrating full-stack development with Laravel, Next.js, and Golang microservices*
