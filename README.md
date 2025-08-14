# Trip Processor & GeoJSON Generator

This PHP script processes GPS tracking data from a CSV file, splits it into separate trips based on time gaps or sudden distance jumps, and outputs each trip as a GeoJSON file for mapping.  
It also logs invalid data rows into a separate file for review.

---

## Features

- **Data cleaning** – Filters out points with invalid latitude/longitude or bad timestamps, logging them to `rejects.log`.
- **Sorting** – Orders all valid points by timestamp.
- **Trip detection** – Starts a new trip when:
  - Time gap between points is **greater than 25 minutes**, or
  - Straight-line distance jump between points is **greater than 2 km**.
- **Trip statistics** – Calculates:
  - Total distance (km)
  - Duration (minutes)
  - Average speed (km/h)
  - Maximum speed (km/h)
- **GeoJSON output** – Generates a `FeatureCollection` where each trip is a `LineString` with a unique color.

---

## Requirements

- PHP 8 or higher
- No external libraries or database needed
- CSV input file must contain the following columns:
  - `device_id`
  - `lat`
  - `lon`
  - `timestamp` (any valid datetime string)

---

## Usage

### 1. From the Command Line

```bash
php kieren.php points.csv output.geojson
```

### 2. From a Web Browser

```
localhost/kieren.php?input=points.csv&output=output.geojson
```
