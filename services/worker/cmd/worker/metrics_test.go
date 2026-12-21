package main

import (
	"encoding/json"
	"log/slog"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestMetrics(t *testing.T) {
	handler := routes("local-test", slog.Default())
	for _, auth := range []bool{false, true} {
		req := httptest.NewRequest("POST", "/internal/metrics", strings.NewReader(`[{"required":2,"completed":1,"submitted":3,"timely":2,"tasks":4,"present":1,"sessions":2,"scores":[{"score":0,"maximum":100,"weight":1},{"score":25,"maximum":50,"weight":3}]},{}]`))
		if auth {
			req.Header.Set("Authorization", "Bearer local-test")
		}
		w := httptest.NewRecorder()
		handler.ServeHTTP(w, req)
		if !auth {
			if w.Code != 401 {
				t.Fatal(w.Code)
			}
			continue
		}
		var data []map[string]any
		if err := json.Unmarshal(w.Body.Bytes(), &data); err != nil || len(data) != 2 {
			t.Fatal(w.Body.String())
		}
		if _, ok := data[0]["progress"]; ok {
			t.Fatal("material completion metric must not be exposed")
		}
		for k, v := range map[string]float64{"average": 37.5, "attendance": 50, "submission": 75, "punctuality": 66.67} {
			if data[0][k] != v || data[1][k] != nil {
				t.Fatal(data)
			}
		}
	}
}
