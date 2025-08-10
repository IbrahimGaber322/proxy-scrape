#!/bin/bash

# Docker setup script for proxy-scrape project

set -e

echo "🚀 Setting up Docker environment for proxy-scrape..."

# Check if Docker is running
if ! docker info > /dev/null 2>&1; then
    echo "❌ Docker is not running. Please start Docker and try again."
    exit 1
fi

# Function to check if environment is dev or prod
check_environment() {
    if [ "$1" = "dev" ]; then
        echo "📦 Setting up development environment..."
        COMPOSE_FILE="docker-compose.dev.yml"
    else
        echo "📦 Setting up production environment..."
        COMPOSE_FILE="docker-compose.yml"
    fi
}

# Function to generate APP_KEY if not exists
generate_app_key() {
    if [ -z "$APP_KEY" ]; then
        echo "🔑 Generating APP_KEY..."
        export APP_KEY="base64:$(openssl rand -base64 32)"
        echo "APP_KEY generated: $APP_KEY"
    fi
}

# Function to setup backend environment
setup_backend_env() {
    if [ ! -f "backend/.env" ]; then
        echo "📝 Creating backend .env file..."
        if [ -f "backend/.env.example" ]; then
            cp backend/.env.example backend/.env
            echo "✅ Copied .env.example to .env"
        else
            echo "APP_KEY=" > backend/.env
            echo "✅ Created basic .env file"
        fi
    fi
}

# Function to build and start services
build_and_start() {
    echo "🔨 Building Docker images..."
    docker-compose -f $COMPOSE_FILE build --no-cache
    
    echo "🚀 Starting services..."
    docker-compose -f $COMPOSE_FILE up -d
    
    echo "⏳ Waiting for services to be ready..."
    sleep 10
    
    echo "🔍 Checking service status..."
    docker-compose -f $COMPOSE_FILE ps
}

# Function to run migrations
run_migrations() {
    echo "🗄️ Running database migrations..."
    docker-compose -f $COMPOSE_FILE exec backend php artisan migrate --force || echo "⚠️ Migration failed, but continuing..."
}

# Function to show logs
show_logs() {
    echo "📋 Recent logs:"
    docker-compose -f $COMPOSE_FILE logs --tail=20
}

# Main execution
case "${1:-dev}" in
    "dev")
        check_environment "dev"
        generate_app_key
        setup_backend_env
        build_and_start
        run_migrations
        show_logs
        echo "✅ Development environment is ready!"
        echo "🌐 Frontend: http://localhost:3000"
        echo "🔧 Backend API: http://localhost:8000"
        echo "🗄️ Database: localhost:3306"
        echo "🔍 Proxy Service: http://localhost:8081"
        ;;
    "prod")
        check_environment "prod"
        generate_app_key
        setup_backend_env
        build_and_start
        run_migrations
        show_logs
        echo "✅ Production environment is ready!"
        echo "🌐 Frontend: http://localhost:3000"
        echo "🔧 Backend API: http://localhost:8000"
        echo "🗄️ Database: localhost:3306"
        echo "🔍 Proxy Service: http://localhost:8081"
        ;;
    "stop")
        echo "🛑 Stopping all services..."
        docker-compose -f docker-compose.yml down
        docker-compose -f docker-compose.dev.yml down
        echo "✅ All services stopped"
        ;;
    "logs")
        if [ "$2" = "prod" ]; then
            docker-compose -f docker-compose.yml logs -f
        else
            docker-compose -f docker-compose.dev.yml logs -f
        fi
        ;;
    "clean")
        echo "🧹 Cleaning up Docker resources..."
        docker-compose -f docker-compose.yml down -v --remove-orphans
        docker-compose -f docker-compose.dev.yml down -v --remove-orphans
        docker system prune -f
        echo "✅ Cleanup completed"
        ;;
    *)
        echo "Usage: $0 {dev|prod|stop|logs|clean}"
        echo "  dev   - Start development environment"
        echo "  prod  - Start production environment"
        echo "  stop  - Stop all services"
        echo "  logs  - Show logs (add 'prod' for production logs)"
        echo "  clean - Clean up Docker resources"
        exit 1
        ;;
esac
