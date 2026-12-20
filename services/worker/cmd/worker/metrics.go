package main

import (
	"encoding/json"
	"math"
	"net/http"
)

type sample struct {
	Required, Completed, Tasks, Submitted, Timely, Sessions, Present int
	Scores                                                           []struct{ Score, Maximum, Weight float64 }
}

func ratio(n, d float64) *float64 {
	if d <= 0 {
		return nil
	}
	v := math.Round(10000*n/d) / 100
	return &v
}

func metrics(w http.ResponseWriter, r *http.Request) {
	var rows []sample
	if err := json.NewDecoder(http.MaxBytesReader(w, r.Body, 8<<20)).Decode(&rows); err != nil || len(rows) > 500 {
		http.Error(w, "Invalid sample", 422)
		return
	}
	out := make([]map[string]*float64, 0, len(rows))
	for _, s := range rows {
		var sum, total float64
		for _, g := range s.Scores {
			if g.Maximum <= 0 || g.Weight <= 0 || g.Score < 0 || g.Score > g.Maximum {
				http.Error(w, "Invalid score", 422)
				return
			}
			sum += g.Score / g.Maximum * g.Weight
			total += g.Weight
		}
		out = append(out, map[string]*float64{
			"progress":    ratio(float64(s.Completed), float64(s.Required)),
			"submission":  ratio(float64(s.Submitted), float64(s.Tasks)),
			"punctuality": ratio(float64(s.Timely), float64(s.Submitted)),
			"attendance":  ratio(float64(s.Present), float64(s.Sessions)),
			"average":     ratio(sum, total),
		})
	}
	w.Header().Set("Content-Type", "application/json")
	json.NewEncoder(w).Encode(out)
}
