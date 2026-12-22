---
title: Data sources
audience: everyone
---

## Open-Meteo: daily weather, soil and air quality {#source-open-meteo}

[Open-Meteo](https://open-meteo.com/) provides modeled weather: a weather model fed by stations, satellites and other observations, filling in places that have no station. Licensed [CC BY 4.0](https://open-meteo.com/en/license).

- **Used by:** [City Explorer](#page-city), [Overview](#page-overview), [Garden & Grow](#page-garden) and [Air Quality](#page-air).
- **Covers:** daily weather shown from 2017; air quality from August 2022. Both run up to yesterday.
- **Updated:** weather once a day; air quality every hour. The last few days are re-read, because the model can revise them.
- **Limits:** a grid of roughly 5 miles; not a measurement at your address.

## National Weather Service: current conditions and alerts {#source-nws}

Readings from stations and active alerts from [api.weather.gov](https://www.weather.gov/documentation/services-web-api), a U.S. government service. This site is not endorsed by the Weather Service.

- **Used by:** the [Right Now card](#chart-city-now).
- **Updated:** checked every 10 minutes.
- **Limits:** one station per community, which may be some miles away; some communities share a station.

## USGS: earthquakes {#source-earthquakes}

The [U.S. Geological Survey earthquake catalog](https://earthquake.usgs.gov/). Public domain.

- **Used by:** [Earthquakes](#page-earthquakes).
- **Updated:** every hour. Recent events are re-read, because USGS revises magnitudes and places after review.

## USGS: groundwater levels {#source-groundwater}

Field measurements from the [USGS Water Data service](https://waterdata.usgs.gov/), including wells measured by partner agencies.

- **Used by:** [Groundwater](#page-groundwater).
- **Updated:** checked daily. Wells are visited in person, often only once or twice a year, so a new reading is rare.

## U.S. Drought Monitor {#source-drought}

Weekly drought statistics for San Bernardino County. The U.S. Drought Monitor is jointly produced by the National Drought Mitigation Center at the University of Nebraska-Lincoln, the United States Department of Agriculture, the National Oceanic and Atmospheric Administration and the National Aeronautics and Space Administration. [droughtmonitor.unl.edu](https://droughtmonitor.unl.edu/)

- **Used by:** [Drought Status](#chart-overview-drought).
- **Covers:** every week since 2000.
- **Updated:** a new map is published on Thursdays; the site checks daily.

## NOAA: observed snow at Big Bear Lake {#source-snow}

Daily readings from a volunteer observer station (USC00040741) in NOAA's [Global Historical Climatology Network](https://www.ncei.noaa.gov/products/land-based-station/global-historical-climatology-network-daily).

- **Used by:** [observed snowfall](#chart-city-snow-observed).
- **Covers:** since 1960. A day the observer did not report is left blank, not counted as zero.
- **Updated:** checked daily.

## Open-Meteo climate models {#source-climate}

Seven high-resolution CMIP6 models from the [Open-Meteo Climate API](https://open-meteo.com/en/docs/climate-api), adjusted to each place's recorded weather. CC BY 4.0, with the CMIP6 terms of use.

- **Used by:** [Climate Projections](#page-climate).
- **Covers:** to 2050.
- **Updated:** not continuously. It is a dated download of the model runs.

## Weather station list {#source-stations}

Station names and places from NOAA's station history list and the National Weather Service, gathered in July 2026.

- **Used by:** [Data Explorer](#page-data).

## Event calendars {#source-events}

Calendars published by local organizations, such as chambers of commerce, the county library and museum, and park districts, plus events people [send in](#page-submit). Most events are reviewed by a person before they appear.

- **Used by:** [Events](#page-events) and [Channels](#page-channels).
- **Updated:** calendar feeds every 30 minutes; others a few times a day or less. A calendar that refuses or changes can leave gaps.

## Research collections {#source-research}

- **Public art and artists:** a research collection about High Desert public art, since edited here and by artists. Pictures keep their own credits.
- **Route 66:** a research collection of corridor sites; photos with a license that allows their use.
- **Farmers markets:** researched schedules, flagged where in doubt, and since edited here.
- **Museums:** desk research from December 2026 of 47 museums, visitor centers and heritage sites, taken from each place's own pages and from city, county and park pages. Nobody phoned or visited, and the notes say where details are not confirmed.
- **Lead a Group:** 18 guides written for this site in December 2026. Each shows as a draft until an editor has reviewed it. The stages of a group's life come from research on how community platforms support their leaders; no text from another organization is copied. Facts about this site come from its own pages and manual; facts about the weather come from general knowledge of the region and are worded loosely.
- **Find Help:** desk research from December 2026 of 181 programs, referrals and directories in six High Desert communities, the county, California and the nation, taken from the providers' own pages, city and county directories and planning documents. The research looked up each page and compared phone numbers and addresses with the page text. Nobody phoned or visited, and none is confirmed. Leads that could not be established, and one closed library, are kept but not shown.
- **Art galleries:** desk research from December 2026 of galleries, studios and art groups in the high desert and nearby, taken from each place's own pages, city and college pages and directories. Nobody phoned or visited, and most records are marked as not confirmed. Records with weaker evidence are kept but not shown; those in the Inland Empire are shown only when a visitor asks for them.
- **Outdoors:** desk research from December 2026 of outdoor places and programs, taken from park, forest, county, city and club pages and trail guides. Nobody visited, and most places are marked to confirm before going. Records outside the valley and its mountain and desert neighbors are kept but not shown.
- **Holiday lights:** the organizers' public map and the [site's signup form](#page-holiday).
