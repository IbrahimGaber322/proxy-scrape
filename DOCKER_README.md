# Docker Setup for Proxy-Scrape

This document provides comprehensive instructions for setting up and running the proxy-scrape project using Docker.

## 🚀 Quick Start

### Prerequisites
- Docker Desktop installed and running
- Git (to clone the repository)

### Automatic Setup (Recommended)

#### Windows (PowerShell)
```powershell
# Start development environment
.\docker-setup.ps1 dev

# Start production environment
.\docker-setup.ps1 prod

# Stop all services
.\docker-setup.ps1 stop

# View logs
.\docker-setup.ps1 logs

# Clean up resources
.\docker-setup.ps1 clean
```

#### Linux/macOS (Bash)
```bash
# Make script executable
chmod +x docker-setup.sh

# Start development environment
./docker-setup.sh dev

# Start production environment
./docker-setup.sh prod

# Stop all services
./docker-setup.sh stop

# View logs
./docker-setup.sh logs

# Clean up resources
./docker-setup.sh clean
```

## 📋 Manual Setup

### Development Environment

1. **Start the development environment:**
   ```bash
   docker-compose -f docker-compose.dev.yml up -d
   ```

2. **Run database migrations:**
   ```bash
   docker-compose -f docker-compose.dev.yml exec backend php artisan migrate
   ```

3. **Access the services:**
   - Frontend: http://localhost:3000
   - Backend API: http://localhost:8000
   - Database: localhost:3306
   - Proxy Service: http://localhost:8081

### Production Environment

1. **Set environment variables (optional):**
   ```bash
   export DB_DATABASE=proxyscrape
   export DB_USERNAME=proxyscrape
   export DB_PASSWORD=your_secure_password
   export APP_KEY=your_laravel_app_key
   ```

2. **Start the production environment:**
   ```bash
   docker-compose -f docker-compose.yml up -d
   ```

3. **Run database migrations:**
   ```bash
   docker-compose -f docker-compose.yml exec backend php artisan migrate
   ```

## 🏗️ Architecture

The project consists of four main services:

### 1. Frontend (Next.js)
- **Port:** 3000
- **Technology:** Next.js 15 with TypeScript
- **Features:** Hot reloading in development, optimized build in production

### 2. Backend (Laravel)
- **Port:** 8000
- **Technology:** Laravel 12 with PHP 8.2
- **Features:** RESTful API, database migrations, caching

### 3. Database (MySQL)
- **Port:** 3306
- **Technology:** MySQL 8.0
- **Features:** Persistent data storage

### 4. Proxy Service (Go)
- **Port:** 8081
- **Technology:** Go 1.19
- **Features:** Proxy scraping and management

## 🔧 Configuration

### Environment Variables

#### Backend (.env)
```env
APP_NAME=Laravel
APP_ENV=local
APP_KEY=base64:your_generated_key
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=proxyscrape
DB_USERNAME=proxyscrape
DB_PASSWORD=proxyscrape
```

#### Frontend
The frontend automatically connects to the backend API at `http://backend:8000/api` within the Docker network.

### Docker Compose Files

- `docker-compose.dev.yml` - Development environment with hot reloading
- `docker-compose.yml` - Production environment with optimized builds

## 🐛 Troubleshooting

### Common Issues

#### 1. Port Already in Use
```bash
# Check what's using the port
netstat -tulpn | grep :3000

# Stop conflicting services or change ports in docker-compose files
```

#### 2. Database Connection Issues
```bash
# Check if MySQL container is running
docker-compose ps

# View MySQL logs
docker-compose logs mysql

# Restart MySQL service
docker-compose restart mysql
```

#### 3. Laravel Permission Issues
```bash
# Fix storage permissions
docker-compose exec backend chown -R www-data:www-data storage bootstrap/cache
docker-compose exec backend chmod -R 775 storage bootstrap/cache
```

#### 4. Frontend Build Issues
```bash
# Clear Next.js cache
docker-compose exec frontend rm -rf .next

# Rebuild frontend
docker-compose build frontend
```

#### 5. Composer Issues
```bash
# Clear Composer cache
docker-compose exec backend composer clear-cache

# Reinstall dependencies
docker-compose exec backend composer install --no-cache
```

### Logs and Debugging

#### View All Logs
```bash
# Development
docker-compose -f docker-compose.dev.yml logs -f

# Production
docker-compose -f docker-compose.yml logs -f
```

#### View Specific Service Logs
```bash
# Backend logs
docker-compose logs backend

# Frontend logs
docker-compose logs frontend

# Database logs
docker-compose logs mysql
```

#### Debug Container
```bash
# Access backend container
docker-compose exec backend bash

# Access frontend container
docker-compose exec frontend sh

# Access database
docker-compose exec mysql mysql -u proxyscrape -p
```

## 🔄 Development Workflow

### Making Changes

1. **Code Changes:** Edit files in your IDE
2. **Hot Reload:** Changes are automatically reflected in development
3. **Database Changes:** Run migrations when needed
4. **Testing:** Use the provided test endpoints

### Database Migrations

```bash
# Create new migration
docker-compose exec backend php artisan make:migration create_new_table

# Run migrations
docker-compose exec backend php artisan migrate

# Rollback migrations
docker-compose exec backend php artisan migrate:rollback
```

### Seeding Data

```bash
# Run seeders
docker-compose exec backend php artisan db:seed

# Run specific seeder
docker-compose exec backend php artisan db:seed --class=ProductSeeder
```

## 🧹 Maintenance

### Cleanup Commands

```bash
# Stop and remove containers
docker-compose down

# Remove volumes (WARNING: This will delete all data)
docker-compose down -v

# Remove all unused Docker resources
docker system prune -a

# Remove specific images
docker rmi $(docker images -q)
```

### Backup and Restore

```bash
# Backup database
docker-compose exec mysql mysqldump -u proxyscrape -p proxyscrape > backup.sql

# Restore database
docker-compose exec -T mysql mysql -u proxyscrape -p proxyscrape < backup.sql
```

## 📊 Monitoring

### Health Checks

```bash
# Check service status
docker-compose ps

# Check resource usage
docker stats

# Check disk usage
docker system df
```

### Performance Optimization

1. **Use .dockerignore files** to exclude unnecessary files
2. **Multi-stage builds** for smaller production images
3. **Volume mounts** for development hot reloading
4. **Resource limits** in production

## 🔒 Security Considerations

1. **Change default passwords** in production
2. **Use environment variables** for sensitive data
3. **Regular security updates** for base images
4. **Network isolation** between services
5. **Read-only file systems** where possible

## 📞 Support

If you encounter issues:

1. Check the troubleshooting section above
2. View service logs for error messages
3. Ensure Docker Desktop is running
4. Verify all prerequisites are installed
5. Try the cleanup commands and restart

For additional help, check the main README.md file or create an issue in the repository.
