# Docker setup script for proxy-scrape project (PowerShell version)

param(
    [Parameter(Position=0)]
    [ValidateSet("dev", "prod", "stop", "logs", "clean")]
    [string]$Action = "dev"
)

Write-Host "Setting up Docker environment for proxy-scrape..." -ForegroundColor Green

# Check if Docker is running
try {
    docker info | Out-Null
} catch {
    Write-Host "Docker is not running. Please start Docker and try again." -ForegroundColor Red
    exit 1
}

# Function to check if environment is dev or prod
function Check-Environment {
    param([string]$env)
    if ($env -eq "dev") {
        Write-Host "Setting up development environment..." -ForegroundColor Yellow
        $script:COMPOSE_FILE = "docker-compose.dev.yml"
    } else {
        Write-Host "Setting up production environment..." -ForegroundColor Yellow
        $script:COMPOSE_FILE = "docker-compose.yml"
    }
}

# Function to generate APP_KEY if not exists
function Generate-AppKey {
    if (-not $env:APP_KEY) {
        Write-Host "Generating APP_KEY..." -ForegroundColor Yellow
        $env:APP_KEY = "base64:$([Convert]::ToBase64String([Security.Cryptography.RandomNumberGenerator]::GetBytes(32)))"
        Write-Host "APP_KEY generated: $($env:APP_KEY)" -ForegroundColor Green
    }
}

# Function to setup backend environment
function Setup-BackendEnv {
    if (-not (Test-Path "backend\.env")) {
        Write-Host "Creating backend .env file..." -ForegroundColor Yellow
        if (Test-Path "backend\.env.example") {
            Copy-Item "backend\.env.example" "backend\.env"
            Write-Host "Copied .env.example to .env" -ForegroundColor Green
        } else {
            "APP_KEY=" | Out-File -FilePath "backend\.env" -Encoding UTF8
            Write-Host "Created basic .env file" -ForegroundColor Green
        }
    }
}

# Function to build and start services
function Build-AndStart {
    Write-Host "Building Docker images..." -ForegroundColor Yellow
    docker-compose -f $COMPOSE_FILE build --no-cache
    
    Write-Host "Starting services..." -ForegroundColor Yellow
    docker-compose -f $COMPOSE_FILE up -d
    
    Write-Host "Waiting for services to be ready..." -ForegroundColor Yellow
    Start-Sleep -Seconds 10
    
    Write-Host "Checking service status..." -ForegroundColor Yellow
    docker-compose -f $COMPOSE_FILE ps
}

# Function to run migrations
function Run-Migrations {
    Write-Host "Running database migrations..." -ForegroundColor Yellow
    try {
        docker-compose -f $COMPOSE_FILE exec backend php artisan migrate --force
    } catch {
        Write-Host "Migration failed, but continuing..." -ForegroundColor Yellow
    }
}

# Function to show logs
function Show-Logs {
    Write-Host "Recent logs:" -ForegroundColor Yellow
    docker-compose -f $COMPOSE_FILE logs --tail=20
}

# Main execution
switch ($Action) {
    "dev" {
        Check-Environment "dev"
        Generate-AppKey
        Setup-BackendEnv
        Build-AndStart
        Run-Migrations
        Show-Logs
        Write-Host "Development environment is ready!" -ForegroundColor Green
        Write-Host "Frontend: http://localhost:3000" -ForegroundColor Cyan
        Write-Host "Backend API: http://localhost:8000" -ForegroundColor Cyan
        Write-Host "Database: localhost:3306" -ForegroundColor Cyan
        Write-Host "Proxy Service: http://localhost:8081" -ForegroundColor Cyan
    }
    "prod" {
        Check-Environment "prod"
        Generate-AppKey
        Setup-BackendEnv
        Build-AndStart
        Run-Migrations
        Show-Logs
        Write-Host "Production environment is ready!" -ForegroundColor Green
        Write-Host "Frontend: http://localhost:3000" -ForegroundColor Cyan
        Write-Host "Backend API: http://localhost:8000" -ForegroundColor Cyan
        Write-Host "Database: localhost:3306" -ForegroundColor Cyan
        Write-Host "Proxy Service: http://localhost:8081" -ForegroundColor Cyan
    }
    "stop" {
        Write-Host "Stopping all services..." -ForegroundColor Yellow
        docker-compose -f docker-compose.yml down
        docker-compose -f docker-compose.dev.yml down
        Write-Host "All services stopped" -ForegroundColor Green
    }
    "logs" {
        if ($args[0] -eq "prod") {
            docker-compose -f docker-compose.yml logs -f
        } else {
            docker-compose -f docker-compose.dev.yml logs -f
        }
    }
    "clean" {
        Write-Host "Cleaning up Docker resources..." -ForegroundColor Yellow
        docker-compose -f docker-compose.yml down -v --remove-orphans
        docker-compose -f docker-compose.dev.yml down -v --remove-orphans
        docker system prune -f
        Write-Host "Cleanup completed" -ForegroundColor Green
    }
    default {
        Write-Host "Usage: .\docker-setup.ps1 {dev|prod|stop|logs|clean}" -ForegroundColor Yellow
        Write-Host "  dev   - Start development environment" -ForegroundColor White
        Write-Host "  prod  - Start production environment" -ForegroundColor White
        Write-Host "  stop  - Stop all services" -ForegroundColor White
        Write-Host "  logs  - Show logs (add 'prod' for production logs)" -ForegroundColor White
        Write-Host "  clean - Clean up Docker resources" -ForegroundColor White
        exit 1
    }
}
