---
title: Data sources
audience: everyone
---

## Open-Meteo: daily weather, soil and air quality {#source-open-meteo}

[Open-Meteo](https://open-meteo.com/) provides modeled weather: a weather model fed by stations, satellites and other observations, filling in places that have no station. Licensed [CC BY 4.0](https://open-meteo.com/en/license).

- **Used by:** [Weather by Town](#page-city), [Overview](#page-overview), [Garden & Grow](#page-garden) and [Air Quality](#page-air).
- **Covers:** daily weather shown from 2017; air quality from August 2022. Both run up to yesterday.
- **Updated:** weather once a day; air quality every hour. The last few days are re-read, because the model can revise them.
- **Limits:** squares about 6 miles wide; not a measurement at your address.

## NOAA stations and Daymet: temperature correction {#source-temperature-correction}

In this region the weather model's days run too cool and its nights too warm, so on its own it shows too few freezing nights and too few days at 100°F. The site corrects the daily highs and lows before showing them. For each month, the model's values are matched to those of a better record, coldest with coldest and hottest with hottest.

- **Barstow, Big Bear City, Joshua Tree, Palmdale, Spring Valley Lake, Victorville and Yermo** are matched to a weather station within 5 miles, from NOAA's [Global Historical Climatology Network](https://www.ncei.noaa.gov/products/land-based-station/global-historical-climatology-network-daily).
- **The other 29 communities** are matched to [Daymet](https://daymet.ornl.gov/), a map of daily weather drawn from station readings, in squares of 1 kilometer.
- **Used by:** [Weather by Town](#page-city), [Overview](#page-overview), [Compare Towns](#page-compare), [Garden & Grow](#page-garden) frost and winter cold, and the usual temperatures on outdoor events. "Feels like" moves by the same number of degrees.
- **Not corrected:** rain, wind, sun, soil and snow, and the recorded figures on [Climate Projections](#page-climate).
- **Limits:** the correction is worked out from 2017 to 2025. In communities matched to Daymet, freezing nights in low ground are probably still too few.

Daymet: Thornton, M.M., and others, 2022. *Daymet: Daily Surface Weather Data on a 1-km Grid for North America, Version 4 R1.* ORNL DAAC. [doi.org/10.3334/ORNLDAAC/2129](https://doi.org/10.3334/ORNLDAAC/2129)

## National Weather Service: readings, alerts and forecast {#source-nws}

Station readings, active alerts and the seven-day forecast from [api.weather.gov](https://www.weather.gov/documentation/services-web-api), a U.S. government service. This site is not endorsed by the Weather Service.

- **Used by:** [the top of Weather by Town](#chart-city-now), [This week against the usual](#chart-city-week), the alerts and forecast on the [Overview](#chart-overview-pick), and this week's frost on [Garden & Grow](#page-garden).
- **Updated:** when someone opens one of these pages: alerts at most every 5 minutes, readings every 10 minutes and the forecast every hour.
- **Limits:** the reading comes from the nearest station with a new one, within 12 miles and 700 feet of height, and some communities have none. When the Weather Service cannot be reached the page may show no alert although there is one. For warnings, go to [weather.gov](https://www.weather.gov/).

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

- **Used by:** [Drought](#chart-overview-drought).
- **Covers:** every week since 2000.
- **Updated:** a new map is published on Thursdays; the site checks daily.

## USGS: height of the land {#source-elevation}

The shaded ground under the Overview's map is drawn from the [USGS National Map 3D Elevation Program (3DEP)](https://www.usgs.gov/3d-elevation-program). Public domain. Data available from U.S. Geological Survey, National Geospatial Program.

- **Used by:** the map in [Pick a day, or a month](#chart-overview-pick).
- **Covers:** one picture made in December 2026, with a height about every 200 yards. It is there to show where the mountains are, not to measure from.
- **Limits:** the height given for each town is that of one place in it. A town on a slope can be hundreds of feet higher or lower elsewhere.

## USDA soil survey {#source-soil-survey}

The [Soil Survey Geographic Database (SSURGO)](https://www.nrcs.usda.gov/resources/data-and-reports/soil-survey-geographic-database-ssurgo) of the USDA Natural Resources Conservation Service. Public domain.

- **Used by:** [The ground around town](#chart-garden-ground) and how long a soaking lasts, on Garden & Grow.
- **Covers:** the soils mapped in a square four miles across around the center of each of the 36 towns, read in December 2026. Each figure is an average over that land, by area.
- **Limits:** it is a map of natural ground. Rock, washes and pavement are left out, and it does not know what was done to a yard.

## University of California: garden tables {#source-garden-tables}

What seeds, plants and fruit trees need, from the University of California's gardening programs.

- [Soil warmth for seeds, and days to come up](https://ucanr.edu/program/uc-master-gardener-program/seed-germination-temperature-and-timing): UC Master Gardener Program, after J. F. Harrington.
- **Days from seed to harvest, and the heat at which tomatoes stop setting fruit:** UC Marin Master Gardeners, *Backyard to Belly*, 2016. Where it gives no number of days, 60 is used.
- [The share of water each kind of plant uses](https://ucanr.edu/site/center-landscape-urban-horticulture/plant-factor-or-crop-coefficient-whats-difference): UC Center for Landscape and Urban Horticulture.
- [Winter cold for fruit trees](https://ipm.ucanr.edu/home-and-landscape/site-selection-fruit/): UC Statewide Integrated Pest Management Program.
- **Used by:** [Garden & Grow](#page-garden).
- **Limits:** they are for California in general. No planting calendar made for the high desert was found to check the dates against.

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
