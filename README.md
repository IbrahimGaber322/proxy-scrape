# ProxyScrape Technical Assessment

A full-stack web scraping service built with Laravel (PHP), Next.js (React), and Golang microservice for ProxyScrape technical assessment.

## 🏗️ Architecture Overview

- **Backend**: Laravel 12 API with MySQL database for storing scraped product data
- **Frontend**: Next.js 15 React application with TypeScript and Tailwind CSS
- **Microservice**: Golang proxy management service for rotating proxies
- **Database**: MySQL 8.0 for persistent product storage
- **Containerization**: Docker support for easy deployment

## 📁 Project Structure

```
proxy-scrape/
├── backend/                 # Laravel PHP application
│   ├── app/
│   │   ├── Models/Product.php
│   │   ├── Services/ScrapingService.php
│   │   └── Http/Controllers/API/ProductController.php
│   ├── database/migrations/
│   ├── routes/api.php
│   ├── Dockerfile
│   └── nginx.conf
├── frontend/                # Next.js React application
│   ├── src/
│   │   ├── app/products/page.tsx
│   │   ├── components/ProductCard.tsx
│   │   ├── services/api.ts
│   │   └── types/product.ts
│   ├── Dockerfile           # Production (optimized)
│   ├── Dockerfile.dev       # Development (hot reload)
│   └── next.config.ts
├── proxy-service/           # Golang microservice
│   ├── main.go
│   ├── go.mod
│   └── Dockerfile
├── docker-compose.yml       # Production environment
├── docker-compose.dev.yml   # Development environment
└── README.md
```

## 🚀 Quick Start with Docker

### Development (with Hot Reload)
```bash
# Clone the repository
git clone <repository-url>
cd proxy-scrape

# Start development environment with hot reload
docker-compose -f docker-compose.dev.yml up --build

# View logs (optional)
docker-compose -f docker-compose.dev.yml logs -f
```

### Production (Optimized)
```bash
# Start production environment
docker-compose up --build -d

# With custom environment variables
DB_PASSWORD=secure_password docker-compose up -d
```

**Access the application:**
- Frontend: http://localhost:3000
- Laravel API: http://localhost:8000/api
- Golang Proxy Service: http://localhost:8081/api/v1
- MySQL Database: localhost:3306

## 🛠️ Manual Setup

### Prerequisites

- PHP 8.2+
- Node.js 18+
- Go 1.19+
- MySQL 8.0+
- Composer
- NPM

### Backend (Laravel)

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
DB_USERNAME=your_username
DB_PASSWORD=your_password

# Run migrations
php artisan migrate

# Seed sample data (optional)
php artisan db:seed --class=ProductSeeder

# Start the server
php artisan serve
```

### Frontend (Next.js)

```bash
cd frontend

# Install dependencies
npm install

# Create environment file
echo "NEXT_PUBLIC_API_URL=http://localhost:8000/api" > .env.local

# Start development server
npm run dev
```

### Proxy Service (Golang)

```bash
cd proxy-service

# Install dependencies
go mod tidy

# Run the service
go run main.go
```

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

## ✨ Features

### Web Scraping
- **Guzzle HTTP client** for robust HTTP requests
- **User-agent rotation** to mimic different browsers
- **Proxy integration** via Golang microservice
- **DOM parsing** for extracting product data
- **Error handling** and logging

### Frontend
- **Responsive design** with Tailwind CSS
- **Auto-refresh** every 30 seconds
- **Product grid layout** with image support
- **Real-time updates** from API
- **TypeScript** for type safety

### Proxy Management
- **Round-robin** and **random** proxy selection
- **Proxy health monitoring**
- **REST API** for proxy management
- **CORS support** for frontend integration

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

1. **Start all services** (Docker or manual setup)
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

## 🐳 Docker Configuration

We provide separate configurations for different environments:

### Development (`docker-compose.dev.yml`)
- **Hot reload** enabled for frontend
- **Volume mounting** for live code sync
- **Development dependencies** included
- **Debug mode** enabled
- **File watching** with polling
- **Separate containers** with `_dev` suffix

### Production (`docker-compose.yml`)
- **Multi-stage builds** for optimized images
- **Standalone Next.js** output (~150MB vs ~500MB)
- **Security hardening** (non-root users)
- **Restart policies** for reliability
- **Environment variables** support
- **Production optimizations**

### Docker Files Structure
```
frontend/
├── Dockerfile          # Production (multi-stage, optimized)
├── Dockerfile.dev      # Development (hot reload)
└── next.config.ts      # Standalone output enabled

docker-compose.yml      # Production environment
docker-compose.dev.yml  # Development environment
```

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
# Development logs
docker-compose -f docker-compose.dev.yml logs backend
docker-compose -f docker-compose.dev.yml logs frontend
docker-compose -f docker-compose.dev.yml logs proxy-service

# Production logs
docker-compose logs backend
docker-compose logs frontend
docker-compose logs proxy-service

# Laravel logs
tail -f backend/storage/logs/laravel.log
```

### Environment-Specific Commands

```bash
# Development
docker-compose -f docker-compose.dev.yml up --build          # Start dev environment
docker-compose -f docker-compose.dev.yml down               # Stop dev environment
docker-compose -f docker-compose.dev.yml restart frontend   # Restart frontend only

# Production
docker-compose up --build -d                                # Start prod environment
docker-compose down                                          # Stop prod environment
docker-compose restart frontend                             # Restart frontend only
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
