package main

import (
	"reflect"
	"strings"
	"testing"
)

func TestSheet(t *testing.T) {
	rows := [][]string{{"name", "email", "student_number", "class"}, {"A & B", "a@example.test", "001", "X"}}
	for _, format := range []string{"csv", "xlsx"} {
		b, err := writeSheet(rows, format)
		if err != nil {
			t.Fatal(err)
		}
		got, err := parseSheet(b, format)
		if err != nil || !reflect.DeepEqual(got, rows) {
			t.Fatal(err, got)
		}
	}
	for _, s := range []string{"=1+2", " +1", "\t-4", "@test"} {
		if !strings.HasPrefix(safeCell(s), "'") {
			t.Fatal(s)
		}
	}
	if _, err := parseSheet([]byte("bad"), "xlsx"); err == nil {
		t.Fatal("invalid workbook accepted")
	}
}
