package main

import (
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestHealthRoutes(t *testing.T) {
	const token = "unit-test-token-not-used-by-compose"
	const requestID = "56182c18-db87-4d46-8d36-33ec1bc2c460"
	handler := routes(token, slog.New(slog.NewTextHandler(io.Discard, nil)))

	tests := []struct {
		name, path, authorization string
		wantStatus                int
		wantRequestID             string
	}{
		{"liveness", "/livez", "", 204, ""},
		{"authorized", "/internal/health", "Bearer " + token, 204, requestID},
		{"missing token", "/internal/health", "", 401, ""},
		{"invalid token", "/internal/health", "Bearer invalid", 401, ""},
		{"unknown resource", "/api/v1/health", "", 404, ""},
	}

	for _, test := range tests {
		t.Run(test.name, func(t *testing.T) {
			request := httptest.NewRequest(http.MethodGet, test.path, nil)
			request.Header.Set("Authorization", test.authorization)
			request.Header.Set("X-Request-ID", requestID)
			response := httptest.NewRecorder()
			handler.ServeHTTP(response, request)
			if response.Code != test.wantStatus || response.Header().Get("X-Request-ID") != test.wantRequestID {
				t.Fatalf("unexpected response: status %d, headers %v", response.Code, response.Header())
			}
		})
	}
}
