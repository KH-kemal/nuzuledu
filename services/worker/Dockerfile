FROM golang:1.27.5-bookworm AS build
WORKDIR /src
COPY go.mod ./
COPY cmd ./cmd
RUN CGO_ENABLED=0 go build -trimpath -o /out/worker ./cmd/worker

FROM scratch
COPY --from=build /out/worker /worker
USER 65532:65532
ENTRYPOINT ["/worker"]
