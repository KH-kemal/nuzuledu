package main

import (
	"archive/zip"
	"bytes"
	"encoding/csv"
	"encoding/json"
	"encoding/xml"
	"errors"
	"fmt"
	"io"
	"net/http"
	"strings"
	"unicode/utf8"
)

type workbook struct {
	Format string
	Rows   [][]string
	Data   []byte
}

func sheetHandler(w http.ResponseWriter, r *http.Request) {
	var book workbook
	if json.NewDecoder(http.MaxBytesReader(w, r.Body, 24<<20)).Decode(&book) != nil || (book.Format != "csv" && book.Format != "xlsx") {
		http.Error(w, "Format tidak sesuai", 422)
		return
	}
	if len(book.Data) > 0 {
		rows, err := parseSheet(book.Data, book.Format)
		if err != nil || len(rows) < 2 || len(rows) > 501 {
			http.Error(w, "Berkas tidak valid atau lebih dari 500 siswa", 422)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		json.NewEncoder(w).Encode(rows)
		return
	}
	if len(book.Rows) == 0 {
		http.Error(w, "Data kosong", 422)
		return
	}
	result, err := writeSheet(book.Rows, book.Format)
	if err != nil {
		http.Error(w, "Ekspor gagal", 500)
		return
	}
	w.Header().Set("Content-Type", "application/octet-stream")
	w.Write(result)
}

func safeCell(s string) string {
	trimmed := strings.TrimLeft(s, " \t\r\n\ufeff")
	if len(trimmed) > 0 && strings.ContainsRune("=+-@", rune(trimmed[0])) {
		return "'" + s
	}
	return s
}

func writeSheet(rows [][]string, format string) ([]byte, error) {
	var buf bytes.Buffer
	if format == "csv" {
		writer := csv.NewWriter(&buf)
		for _, row := range rows {
			cells := make([]string, len(row))
			for i, s := range row {
				cells[i] = safeCell(s)
			}
			if err := writer.Write(cells); err != nil {
				return nil, err
			}
		}
		writer.Flush()
		return buf.Bytes(), writer.Error()
	}
	z := zip.NewWriter(&buf)
	const rel = "http://schemas.openxmlformats.org/officeDocument/2006/relationships"
	const ns = "http://schemas.openxmlformats.org/spreadsheetml/2006/main"
	const links = "http://schemas.openxmlformats.org/package/2006/relationships"
	for name, body := range map[string]string{
		"[Content_Types].xml":        `<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>`,
		"_rels/.rels":                `<Relationships xmlns="` + links + `"><Relationship Id="rId1" Type="` + rel + `/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
		"xl/workbook.xml":            `<workbook xmlns="` + ns + `" xmlns:r="` + rel + `"><sheets><sheet name="NuzulEdu" sheetId="1" r:id="rId1"/></sheets></workbook>`,
		"xl/_rels/workbook.xml.rels": `<Relationships xmlns="` + links + `"><Relationship Id="rId1" Type="` + rel + `/worksheet" Target="worksheets/sheet1.xml"/></Relationships>`,
	} {
		f, err := z.Create(name)
		if err != nil {
			return nil, err
		}
		if _, err = io.WriteString(f, body); err != nil {
			return nil, err
		}
	}
	sheet, err := z.Create("xl/worksheets/sheet1.xml")
	if err != nil {
		return nil, err
	}
	fmt.Fprintf(sheet, `<worksheet xmlns="%s"><sheetData>`, ns)
	for n, row := range rows {
		fmt.Fprintf(sheet, `<row r="%d">`, n+1)
		for i, cell := range row {
			fmt.Fprintf(sheet, `<c r="%c%d" t="inlineStr"><is><t xml:space="preserve">`, 'A'+i, n+1)
			if err := xml.EscapeText(sheet, []byte(cell)); err != nil {
				return nil, err
			}
			io.WriteString(sheet, "</t></is></c>")
		}
		io.WriteString(sheet, "</row>")
	}
	io.WriteString(sheet, "</sheetData></worksheet>")
	if err := z.Close(); err != nil {
		return nil, err
	}
	return buf.Bytes(), nil
}

type textValue struct {
	Text string   `xml:"t"`
	Rich []string `xml:"r>t"`
}

func (v textValue) value() string { return v.Text + strings.Join(v.Rich, "") }

type xCell struct {
	Ref     string    `xml:"r,attr"`
	Type    string    `xml:"t,attr"`
	Formula *string   `xml:"f"`
	Value   string    `xml:"v"`
	Inline  textValue `xml:"is"`
}

var invalid = errors.New("invalid spreadsheet")

func parseSheet(data []byte, format string) ([][]string, error) {
	if len(data) > 2<<20 {
		return nil, invalid
	}
	var rows [][]string
	if format == "csv" {
		if !utf8.Valid(data) {
			return nil, invalid
		}
		reader := csv.NewReader(bytes.NewReader(bytes.TrimPrefix(data, []byte{0xef, 0xbb, 0xbf})))
		reader.FieldsPerRecord = -1
		for len(rows) <= 501 {
			row, err := reader.Read()
			if err == io.EOF {
				return rows, nil
			}
			if err != nil || len(row) > 30 {
				return nil, invalid
			}
			rows = append(rows, row)
		}
		return nil, invalid
	}
	z, err := zip.NewReader(bytes.NewReader(data), int64(len(data)))
	if err != nil || len(z.File) > 200 {
		return nil, invalid
	}
	parts := map[string][]byte{}
	for _, file := range z.File {
		if file.Name != "xl/sharedStrings.xml" && file.Name != "xl/worksheets/sheet1.xml" {
			continue
		}
		if _, exists := parts[file.Name]; exists {
			return nil, invalid
		}
		f, err := file.Open()
		if err != nil {
			return nil, err
		}
		content, err := io.ReadAll(io.LimitReader(f, (4<<20)+1))
		f.Close()
		if err != nil || len(content) > 4<<20 {
			return nil, invalid
		}
		parts[file.Name] = content
	}
	var shared struct {
		Values []textValue `xml:"si"`
	}
	if b := parts["xl/sharedStrings.xml"]; len(b) > 0 {
		if xml.Unmarshal(b, &shared) != nil {
			return nil, invalid
		}
	}
	decoder := xml.NewDecoder(bytes.NewReader(parts["xl/worksheets/sheet1.xml"]))
	total := 0
	for {
		token, err := decoder.Token()
		if err == io.EOF {
			return rows, nil
		}
		if err != nil {
			return nil, err
		}
		start, ok := token.(xml.StartElement)
		if !ok || start.Name.Local != "row" {
			continue
		}
		var row struct {
			Cells []xCell `xml:"c"`
		}
		if decoder.DecodeElement(&row, &start) != nil || len(row.Cells) > 30 || len(rows) >= 501 {
			return nil, invalid
		}
		values := []string{}
		for _, cell := range row.Cells {
			col := len(values)
			if cell.Ref != "" {
				if cell.Ref[0] < 'A' || cell.Ref[0] > 'Z' || (len(cell.Ref) > 1 && cell.Ref[1] >= 'A') {
					return nil, invalid
				}
				col = int(cell.Ref[0] - 'A')
			}
			if col < len(values) || cell.Formula != nil {
				return nil, invalid
			}
			for len(values) < col {
				values = append(values, "")
			}
			value := cell.Value
			switch cell.Type {
			case "inlineStr":
				value = cell.Inline.value()
			case "s":
				var i int
				if _, err := fmt.Sscan(value, &i); err != nil || i < 0 || i >= len(shared.Values) {
					return nil, invalid
				}
				value = shared.Values[i].value()
			}
			total += len(value)
			if total > 2<<20 {
				return nil, invalid
			}
			values = append(values, value)
		}
		rows = append(rows, values)
	}
}
