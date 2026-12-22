---
title: How the site connects to other services
audience: everyone
---
## How information gets to a page {#connect-overview}

The site collects from most outside sources **on a schedule**, keeps its own copy, and shows that copy. A visit to a weather page does not call the weather services. If a source is down, the page keeps showing what was last collected, so look at the dates.

| What | How often | Section |
|---|---|---|
| Current conditions and alerts | every 10 minutes | [National Weather Service](#source-nws) |
| Earthquakes | every hour | [USGS](#source-earthquakes) |
| Daily weather | daily | [Open-Meteo](#source-open-meteo) |
| Air quality | every hour | [Open-Meteo](#source-open-meteo) |
| Drought, groundwater, observed snow | checked daily | [Data sources](#source-drought) |
| Event calendars | from every 30 minutes to daily | [Event calendars](#source-events) |
| Holiday light map | every 30 minutes, November to January | [Google map](#connect-google-map) |

## Map backgrounds {#connect-maps}

The street maps behind the pins come from [OpenStreetMap](https://www.openstreetmap.org/copyright). **Your browser fetches these map images directly**, so OpenStreetMap's servers see your internet address and which area you are looking at.

## Turning addresses into map points {#connect-geocoding}

To place an event venue, a holiday listing, a farmers market or a museum on a map, the site sends **the street address only** to [Geocodio](https://www.geocod.io/). Public art addresses are looked up with the U.S. Census Bureau's geocoder. This product uses the Census Bureau Data API but is not endorsed or certified by the Census Bureau.

## Holiday light tour map {#connect-google-map}

The tour's organizers keep a Google map. The site reads a copy of it and shows those places beside the listings sent through the site's own form. To correct a place that came from the Google map, ask the organizers through [the form's change request](/holiday-lights/add).

## Event calendars {#connect-calendars}

The site reads each organization's published calendar. It keeps the event's link back to the original. An event that is edited here keeps the edit when the calendar is read again.

## Email and the newsletter signup {#connect-email}

- Messages from the site, such as invitations and review notices, are sent through Postmark.
- The **Subscribe** form at the bottom of the pages sends what you type directly to Mailchimp, which keeps the mailing list.
