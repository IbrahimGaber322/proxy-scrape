package main

import (
	"encoding/json"
	"fmt"
	"log"
	"math/rand"
	"net/http"
	"sync"
	"time"

	"github.com/gorilla/mux"
	"github.com/rs/cors"
)

type Proxy struct {
	Host     string `json:"host"`
	Port     int    `json:"port"`
	Username string `json:"username,omitempty"`
	Password string `json:"password,omitempty"`
	Active   bool   `json:"active"`
	LastUsed time.Time `json:"last_used"`
}

type ProxyManager struct {
	proxies      []Proxy
	currentIndex int
	mutex        sync.RWMutex
}

type ProxyResponse struct {
	Success bool   `json:"success"`
	Data    *Proxy `json:"data,omitempty"`
	Message string `json:"message"`
}

type ProxyListResponse struct {
	Success bool    `json:"success"`
	Data    []Proxy `json:"data"`
	Message string  `json:"message"`
}

var manager *ProxyManager

func init() {
	// Initialize with some sample proxies
	// In production, these would come from a database or external service
	sampleProxies := []Proxy{
		{Host: "proxy1.example.com", Port: 8080, Active: true},
		{Host: "proxy2.example.com", Port: 8080, Active: true},
		{Host: "proxy3.example.com", Port: 3128, Active: true},
		{Host: "proxy4.example.com", Port: 3128, Active: false},
		{Host: "proxy5.example.com", Port: 8888, Active: true},
	}

	manager = &ProxyManager{
		proxies:      sampleProxies,
		currentIndex: 0,
	}

	// Seed random number generator
	rand.Seed(time.Now().UnixNano())
}

func (pm *ProxyManager) GetNextProxy() *Proxy {
	pm.mutex.Lock()
	defer pm.mutex.Unlock()

	activeProxies := pm.getActiveProxies()
	if len(activeProxies) == 0 {
		return nil
	}

	// Round-robin selection
	proxy := &activeProxies[pm.currentIndex%len(activeProxies)]
	proxy.LastUsed = time.Now()
	pm.currentIndex++

	return proxy
}

func (pm *ProxyManager) GetRandomProxy() *Proxy {
	pm.mutex.RLock()
	defer pm.mutex.RUnlock()

	activeProxies := pm.getActiveProxies()
	if len(activeProxies) == 0 {
		return nil
	}

	// Random selection
	index := rand.Intn(len(activeProxies))
	proxy := &activeProxies[index]
	proxy.LastUsed = time.Now()

	return proxy
}

func (pm *ProxyManager) getActiveProxies() []Proxy {
	var active []Proxy
	for _, proxy := range pm.proxies {
		if proxy.Active {
			active = append(active, proxy)
		}
	}
	return active
}

func (pm *ProxyManager) GetAllProxies() []Proxy {
	pm.mutex.RLock()
	defer pm.mutex.RUnlock()
	return pm.proxies
}

func (pm *ProxyManager) AddProxy(proxy Proxy) {
	pm.mutex.Lock()
	defer pm.mutex.Unlock()
	pm.proxies = append(pm.proxies, proxy)
}

func (pm *ProxyManager) ToggleProxyStatus(host string, port int) bool {
	pm.mutex.Lock()
	defer pm.mutex.Unlock()

	for i := range pm.proxies {
		if pm.proxies[i].Host == host && pm.proxies[i].Port == port {
			pm.proxies[i].Active = !pm.proxies[i].Active
			return true
		}
	}
	return false
}

func getNextProxyHandler(w http.ResponseWriter, r *http.Request) {
	proxy := manager.GetNextProxy()
	
	if proxy == nil {
		response := ProxyResponse{
			Success: false,
			Message: "No active proxies available",
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusServiceUnavailable)
		json.NewEncoder(w).Encode(response)
		return
	}

	response := ProxyResponse{
		Success: true,
		Data:    proxy,
		Message: "Next proxy retrieved successfully",
	}

	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(response)
}

func getRandomProxyHandler(w http.ResponseWriter, r *http.Request) {
	proxy := manager.GetRandomProxy()
	
	if proxy == nil {
		response := ProxyResponse{
			Success: false,
			Message: "No active proxies available",
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusServiceUnavailable)
		json.NewEncoder(w).Encode(response)
		return
	}

	response := ProxyResponse{
		Success: true,
		Data:    proxy,
		Message: "Random proxy retrieved successfully",
	}

	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(response)
}

func getAllProxiesHandler(w http.ResponseWriter, r *http.Request) {
	proxies := manager.GetAllProxies()
	
	response := ProxyListResponse{
		Success: true,
		Data:    proxies,
		Message: "All proxies retrieved successfully",
	}

	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(response)
}

func addProxyHandler(w http.ResponseWriter, r *http.Request) {
	var proxy Proxy
	
	if err := json.NewDecoder(r.Body).Decode(&proxy); err != nil {
		response := ProxyResponse{
			Success: false,
			Message: "Invalid JSON payload",
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusBadRequest)
		json.NewEncoder(w).Encode(response)
		return
	}

	// Set default values
	proxy.Active = true
	proxy.LastUsed = time.Now()

	manager.AddProxy(proxy)

	response := ProxyResponse{
		Success: true,
		Data:    &proxy,
		Message: "Proxy added successfully",
	}

	w.Header().Set("Content-Type", "application/json")
	w.WriteHeader(http.StatusCreated)
	json.NewEncoder(w).Encode(response)
}

func toggleProxyHandler(w http.ResponseWriter, r *http.Request) {
	vars := mux.Vars(r)
	host := vars["host"]
	
	var port int
	if _, err := fmt.Sscanf(vars["port"], "%d", &port); err != nil {
		response := ProxyResponse{
			Success: false,
			Message: "Invalid port number",
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusBadRequest)
		json.NewEncoder(w).Encode(response)
		return
	}

	success := manager.ToggleProxyStatus(host, port)
	
	if !success {
		response := ProxyResponse{
			Success: false,
			Message: "Proxy not found",
		}
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusNotFound)
		json.NewEncoder(w).Encode(response)
		return
	}

	response := ProxyResponse{
		Success: true,
		Message: "Proxy status toggled successfully",
	}

	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(response)
}

func healthCheckHandler(w http.ResponseWriter, r *http.Request) {
	response := map[string]interface{}{
		"status":  "healthy",
		"service": "proxy-management",
		"time":    time.Now(),
		"version": "1.0.0",
	}

	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(response)
}

func main() {
	router := mux.NewRouter()

	// API routes
	api := router.PathPrefix("/api/v1").Subrouter()
	api.HandleFunc("/proxy/next", getNextProxyHandler).Methods("GET")
	api.HandleFunc("/proxy/random", getRandomProxyHandler).Methods("GET")
	api.HandleFunc("/proxies", getAllProxiesHandler).Methods("GET")
	api.HandleFunc("/proxies", addProxyHandler).Methods("POST")
	api.HandleFunc("/proxy/{host}/{port}/toggle", toggleProxyHandler).Methods("PUT")
	api.HandleFunc("/health", healthCheckHandler).Methods("GET")

	// Setup CORS
	c := cors.New(cors.Options{
		AllowedOrigins: []string{"http://localhost:3000", "http://localhost:8000"},
		AllowedMethods: []string{"GET", "POST", "PUT", "DELETE", "OPTIONS"},
		AllowedHeaders: []string{"*"},
	})

	handler := c.Handler(router)

	port := ":8081"
	fmt.Printf("Proxy Management Service starting on port %s\n", port)
	fmt.Println("Available endpoints:")
	fmt.Println("  GET  /api/v1/proxy/next - Get next proxy (round-robin)")
	fmt.Println("  GET  /api/v1/proxy/random - Get random proxy")
	fmt.Println("  GET  /api/v1/proxies - Get all proxies")
	fmt.Println("  POST /api/v1/proxies - Add new proxy")
	fmt.Println("  PUT  /api/v1/proxy/{host}/{port}/toggle - Toggle proxy status")
	fmt.Println("  GET  /api/v1/health - Health check")

	log.Fatal(http.ListenAndServe(port, handler))
}
