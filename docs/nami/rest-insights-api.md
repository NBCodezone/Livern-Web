# Nami Rest Insights API (copy of the partner docs, retrieved 2026-12-02)

Source: https://namiai.notion.site (page 88f3665d440a481b930831ff21c75422)

Rest Insights API

# Document Changes
Date | Change
09-MAY-2024 | Original release
28-APR-2025 | Add support for version 2 of rest insights algorithm.

## Overview
nami rest tracking provides an overview of rest detected in a zone or a room. For rest insights to work the place must have a time zone set.
Rest tracking exposes two sets of data: rest insights and rest events history. Insights gives you an information on when person went to bed and got out of bed, as well as total rest duration and number of interruptions during the night. Events show intervals when rest was detected, they are similar to motion events.
Rest tracking is performed continuously, but the data is processed in batch several times every day (in the time zone of each place). The data is then made available via push and poll API.

### Understanding Attribute day In Rest Information
Both insights and rest events have an attribute day which is used for querying or to indicate what rest events are related to a particular insight. Day is a specific date, f.e. 2024-03-19 and rest insights for that day relate to rest events which happened overnight from March 18 to March 19.
Day in Rest Information v1.jpg
For a example: a person went to bed on March 18 at 22:15:31, fell asleep after a while, slept without interruptions and got out up and out of bed on March 19 at 07:12:31. This activity will produce a rest insight associated to day = 2024-03-19, went_to_bed_time set to 2024-03-18T22:15:31 and out_of_bed_time set to 2024-03-19T07:12:31. It will also produce one rest interval associated to day = 2024-03-19 and start and end times more closely tracked to when user fell asleep than went to bed / out of bed times.

# Rest insight algorithms
We provide 2 algorithms: one based on the WiDAR and one based on zone Wi-Fi sensing. The output format of data for the algorithm differs slightly because they are produced by different sets of devices. The changes are summarised below, and the changes are reflected in API output examples.
Algorithm Codename | Description
v1 | Rest tracking algorithm built for WiDAR. It reports insights associated with a specific device. The output of this algorithm has the following keys to identify which device produced the insight: device_id , room_id
v2 | Rest tracking algorithm built for zone wi-fi sensing. The output of this algorithm has the key to identify the zone zone_id .
```JSON
{
    "urn": "urn:namisurf:rest_insight:1558dd0b-b9bb-4665-99c2-cce819edab2c",
    "id": "1558dd0b-b9bb-4665-99c2-cce819edab2c",
    "algorithm": "v1",
    // Algorithm V1 has fields for device_id and room_id
    "device_id": "dc3643b131b1",
    "room_id": "6bc1da69-afb9-4736-9e05-30b43e60098f",
    "total_rest_minutes": 771, // total rest time in minutes
    "no_of_interruptions": 2,
    "day": "2024-03-13",
    "went_to_bed_time": "2024-03-12T13:02:04Z", // could be missing
    "out_of_bed_time": "2024-03-13T02:39:45Z" // could be missing
}
    
{
    "algorithm": "v2",
    "urn": "urn:namisurf:rest_insight:34fde98b-0eff-4b1f-806c-81b0d820a098",
    "id": "34fde98b-0eff-4b1f-806c-81b0d820a098",
    // Algorithm V2 has a field for zone_id but no device id nor room_id
    "zone_id": "89756656-c181-46d4-87e3-78bacb6831dc",
    "total_rest_minutes": 730, // total rest time in minutes
    "no_of_interruptions": 1,
    "day": "2024-03-13",
    "went_to_bed_time": "2024-03-12T13:07:32Z", // could be missing
    "out_of_bed_time": "2024-03-13T01:17:32Z" // could be missing
}
```

## Retrieve Rest Insights History
This API allows you to retrieve a list of rest insights for the place. It supports queries to return rest insights in a specified time interval. 
Each rest insight corresponds to the night before day of insight. F.e. insights for 2024-03-19 cover the night from 18 of March to 19 of March.
Results are paginated and no more than 50 insights are returned in a response.
Request URL /v1/rest-insights
Request Method: GET
Auth required: Place Access Token
Request Parameters
- from - Date from which the rest insights for the place are requested. The date should be provided in the ISO8601 format (YYYY-MM-DD). If the from parameter is not specified the API returns insights starting 30 days from the current day (in UTC time zone). Optional
- to - Date until which the rest insights for the place are requested. The date should be provided in the ISO8601 format (YYYY-MM-DD). If the to parameter is not specified it defaults to the current day (in UTC time zone). Optional
- algorithm - Name of the algorithm which produces rest insights. One of: v1, v2. If empty then v1 is assumed automatically. 
Request Examples
```Plain Text
GET /v1/rest-insights

Requests rest insights of the place for the past 30 days
```
```Plain Text
GET /v1/rest-insights?from=2024-03-12

Requests rest insights from 2024-03-12 until the current day
```
```Plain Text
GET /v1/rest-insights?from=2024-03-12&to=2024-03-15

Requests rest insights between days 2024-03-12 & 2024-03-15   
```
```Plain Text
GET /v1/rest-insights?cursor=abcdefOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg

Requests the next page of results specified by a cursor
```

### Success Response
HTTP Response Code: 200 OK
```JSON
{
  "total": 60,
  "per_page": 50,
  // Use this to request the next page. It could be empty if there are no more
  // results to fetch.
  "next_page_cursor": "abcdefOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg",  
  "rest_insights": [
    {
    	"urn": "urn:namisurf:rest_insight:1558dd0b-b9bb-4665-99c2-cce819edab2c",
	    "id": "1558dd0b-b9bb-4665-99c2-cce819edab2c",
	    "algorithm": "v1",
	    // Algorithm V1 has fields for device_id and room_id
	    "device_id": "dc3643b131b1",
	    "room_id": "6bc1da69-afb9-4736-9e05-30b43e60098f",
      "total_rest_minutes": 771, // total rest time in minutes
      "no_of_interruptions": 2,
      "day": "2024-03-13",
      "went_to_bed_time": "2024-03-12T13:02:04Z", // could be missing
      "out_of_bed_time": "2024-03-13T02:39:45Z" // could be missing
    }
    // .. other events
  ]
}
```
```JSON
{
  "total": 60,
  "per_page": 50,
  // Use this to request the next page. It could be empty if there are no more
  // results to fetch.
  "next_page_cursor": "abcdefOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg",  
    "rest_insights": [
      {
        "algorithm": "v2",
      	"urn": "urn:namisurf:rest_insight:34fde98b-0eff-4b1f-806c-81b0d820a098",
	      "id": "34fde98b-0eff-4b1f-806c-81b0d820a098",
	      // Algorithm V2 has a field for zone_id but no device id nor room_id
  	    "zone_id": "89756656-c181-46d4-87e3-78bacb6831dc",
        "total_rest_minutes": 730, // total rest time in minutes
        "no_of_interruptions": 1,
        "day": "2024-03-13",
        "went_to_bed_time": "2024-03-12T13:07:32Z", // could be missing
        "out_of_bed_time": "2024-03-13T01:17:32Z" // could be missing
      }
      // .. other events
    ]
}
```

### Error Response
Condition: When the cursor is malformed.
Code: 400 Bad Request
Content
```JSON
{ "error": "Cursor is malformed" }
```
Condition: When from is older than 30 days
Code: 400 Bad Request
Content
```JSON
{ "error": "Parameter `from` should not be older than 30 days" }
```
Condition: When from is larger or equal to 
Code: 400 Bad Request
Content
```JSON
{ "error": "Parameter `from` should be less than `to`" }
```
Condition: When parameter from or to is invalid
Code: 400 Bad Request
Content
```JSON
{ "error": "Parameter 'from' is invalid" }
```
```JSON
{ "error": "Parameter 'to' is invalid" }
```

## Retrieve Rest Events History
This API allows you to retrieve a list of rest events for a specified time. Each event represents an interval when rest was detected by a specific WiDAR (v1 algorithm) or by the Wi-Fi sensing devices in the zone (v2 algorithm).

Results are paginated and return no more than 50 events at a time. We may adjust this value later for performance reasons.
Request URL /v1/rest-events
Request Method: GET
Auth required: Place Access Token
Request Parameters
- from — the start of the interval to fetch events. Unix timestamp (a number of seconds since the beginning of the Unix epoch, UTC). This condition includes the ends — it will return events that started on the from time, and it will also include events that started before the from time but ended after it. We do not guarantee storage of events over 3 months old. Required. 
- to — end of the interval to fetch events. Unix timestamp (a number of seconds since the beginning of the Unix epoch, UTC). The requested time interval (to - from) should not exceed 3 days. Optional — If the parameter is not provided, current time is assumed.
- algorithm - Name of the algorithm which produces rest insights. One of: v1, v2. If empty then v1 is assumed automatically. 
- cursor — The cursor returned by one of the previous requests to this API in case there were too many events to return. If you provide a cursor to the request, then all other request parameters will be ignored since the cursor is aware of the set of filters that were used to start it.
If from or to timestamps fall into the middle of some event, then those events will be returned by the API. See the illustration below for a graphical explanation
Continuous Events QUery(1).png
Request Examples
```Plain Text
GET /v1/rest-events?from=1675075599&to=1675248536

Requests rest events from 2023-01-30 10:47:59 UTC until 2023-02-01 10:48:56 UTC
```
```Plain Text
GET /v1/rest-events?cursor=eyJhbGciOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg

Request the next page of results for a previously supplied set of times.
```

### Success Response
HTTP Response Code: 200 OK
Content example
```JSON
{
  "total": 72,
  "per_page": 50,
  "next_page_cursor": "eyJhbGciOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg", // Use this to request the next page
  "events": [
    {
      "algorithm": "v1",
      "urn": "urn:namisurf:rest_event:faf3cebc-411e-44f5-aa71-b94fdd2d40fd",
      "id": "faf3cebc-411e-44f5-aa71-b94fdd2d40fd",
      "device_id": "dc3643b131b1",
      "room_id": "b4aa6814-0dea-4342-8c62-a6c2a7458a39",
      "started_at": "2023-01-30T10:57:59.115Z",
      "ended_at": "2023-01-30T13:03:59.115Z"
    }
    // .. 49 other events
  ]
}
```
```JSON
{
  "total": 72,
  "per_page": 50,
  "next_page_cursor": "eyJhbGciOiJIUzI1NiJ9.eyJfX2EiOjE2NzUyMjg1MzYsImZyb20iOjE2NzUwNzU1OTksInRvIjoxNjc1MjQ4NTM2fQ.OYedkp9jVSpC1K9aTYr-iFnqKWpyC7nCFN5d7VA5CQg", // Use this to request the next page
  "events": [
    {
      "algorithm": "v2",
      "urn": "urn:namisurf:rest_event:faf3cebc-411e-44f5-aa71-b94fdd2d40fd",
      "id": "faf3cebc-411e-44f5-aa71-b94fdd2d40fd",
      "zone_id": "89756656-c181-46d4-87e3-78bacb6831dc",
      "started_at": "2023-01-30T10:57:59.115Z",
      "ended_at": "2023-01-30T13:03:59.115Z"
    }
    // .. 49 other events
  ]
}
```

### Error Response
Condition: When the cursor is malformed.
Code: 400 Bad Request
Content
```JSON
{ "error": "Cursor is malformed" }
```
Condition: When requested time interval (to-from) is too long
Code: 400 Bad Request
Content
```JSON
{ "error": "Requested interval is too long" }
```
Condition: When from is larger or equal to (for example from = 10, to = 2)
Code: 400 Bad Request
Content
```JSON
{ "error": "Parameter `from` should be less than `to`" }
```
Condition: When the required parameter (f.e. from) is invalid or missing (f.e. not a number).
Code: 400 Bad Request
Content
```JSON
{ "error": "Parameter 'from' is invalid" }
```
