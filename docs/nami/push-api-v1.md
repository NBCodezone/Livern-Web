# Nami Push API v1 (copy of the partner docs, retrieved 2026-12-02)

Source: https://namiai.notion.site/Push-API-v1-738ccba6ef2d41b297b4c4022451e70d

Push API v1
This API is available in beta.
nami uses webhooks to notify partner backend servers when events occur in places managed by partners, or linked to partners via user-initiated OAuth flow. 
Events are delivered as JSON Web Tokens (JWT) so you can check their authenticity.

# Document Changes
Date | Change
07-NOV-2024 | Motion State and Device State events now include a field previous_data which carries information about state attributes from the previous notification about the same zone or device.

# Events Overview
The body of the JWT payload consists of standard claims, an event_type field, and event-specific attributes. After decoding a payload looks like this:
```JSON
{
  "iss": "https://nami.surf",
  "aud": "D6MKXgkf2JiQGxB",
  "exp": 1645093274,
  "jti": "f6964455-dd5b-4c88-8d4b-e6f3e22dc5ee",
  "sub": 142,
  "place_id": 142,
  "event_type": "device_state",
  "event": {
    // this and other event-specific payloads are described below
    "device_id": "dc3643b00c05",
    "online": true,
    "state": { "on": true },
    "event_time_ms": 1645093299026,
  }
}
```
nami will populate the following standard claims defined in the RFC 7519 and custom claims:
claim | value
iss | Because nami generated the token, the value is https://nami.surf
aud | Client id for your integration. You should check this claim to make sure you are not a subject of a replay attack using events captured by another client.
exp | Expiration time for the data indicating when it should be discarded. A number of seconds since Unix epoch in UTC.
We set expiration to 1 minute after the payload is generated for an attempt to delivery. 
jti | Unique identifier of the event. nami uses UUIDs for this.
sub | identifies the principal that is the subject of the JWT. This is a place id you can retrieve from Retrieve Topology and Motion Data API Call. This field is a number and is only present for legacy integrations. All new integrations should use claim place_id described below
place_id | This is a place id you can retrieve from Retrieve Topology and Motion Data API Call. Number.

## Device State
Event Type: device_state
Content example
```JSON
{
  "device_id": "dc3643b00c05",
  "online": true,
  "state": { "on": true },
  "previous_data": {
    "online": true,
    "state": { "on": false }
  },
  "event_time_ms": 1645093299026,
}

{
  "device_id": "dc3643b00c05",
  "online": true,
  "state": { "on": true },
  "previous_data": null,
  "event_time_ms": 1645093299026,
}

{
  "device_id": "dc3643b00c05",
  "online": true,
  "state": { "on": true },
  "event_time_ms": 1645093299026,
}
```
Description | Field
A unique ID of the device in the place. | device_id
A flag indicating if the device is online (true) or offline (false). | online
The state of the device hardware. Fields in the state object are determined by the type of the device. See Device Types and Commands for details. | state
A flag indicating if the relay is turned on (true) or turned of (false) on the plug. | state.on
Data reported in the previous event about the same device. Previous data field could be NULL or missing. F.e when you receive the first event about the device. | previous_data
The value of the online flag from the preceding event | previous_data.online
State of the device hardware from the preceding event. See field state above for more details. | previous_data.state
The time when the event occurred. A number of milliseconds since the Unix epoch in UTC. | event_time_ms

## Motion State
Event Type: motion_state
This event is created whenever zone motion detection state or the health of the mesh change.
Content example
```JSON
{
  "zone_id": "ff9bb897-3e89-4bad-8a90-d3f41755adb2",
  "event_time_ms": 1645093299026,
  "is_motion": true,
  "health": "healthy",
  "previous_data": {
    "is_motion": false,
    "health": "healthy"
  }
}

{
  "zone_id": "ff9bb897-3e89-4bad-8a90-d3f41755adb2",
  "event_time_ms": 1645093299026,
  "is_motion": true,
  "health": "healthy",
  "previous_data": null
}


{
  "zone_id": "ff9bb897-3e89-4bad-8a90-d3f41755adb2",
  "event_time_ms": 1645093299026,
  "is_motion": true,
  "health": "healthy"
}
```
Description | Field
An identifier of the zone where the change in motion detection triggered an event.  | zone_id
A flag indicating if the event happened because motion was detected (true) or because motion was previously detected and is now stopped (false). | is_motion
Indicated the health of the sensing mesh in the zone. See Sensing Health of a Zone for an explanation of possible values. | health
The time when the event occurred. A number of milliseconds since the Unix epoch in UTC. | event_time_ms
Contains motion detection flag and health from the preceding event. Previous data could be NULL or missing. F.e when you receive the first motion event in the zone. | previous_data
See documentation for is_motion field above | previous_data.is_motion
See documentation for health field above | previous_data.health

## Place Topology 
Event Type: place_topology
This event is created whenever devices are added or removed in the place. To actually retrieve the new topology you need to call Retrieve Topology And Motion Data API.
```JSON
{
  "event_time_ms": 1645093299026,
}
```
Description | Field
The time when the event occurred. A number of milliseconds since the Unix epoch in UTC. | event_time_ms

## Rest Insight for Algorithm V1 (WiDAR-specific rest insights)
Event Type: rest_insight
This event is created whenever a new rest insight and rest events are available. To  retrieve insights and rest events you need to use Rest Insights API.
Our goal is to calculate rest insights closer to the time person wakes up, but people do not wake up at the same time every day, and they can also fall asleep again after waking, so there is no ideal fixed time to determine the time of the calculation. So Rest Insights are calculated multiple times a day — shortly after 6, 7, 8, 9, 10, 11, 12 (noon). On each run we will check if newly produced data is different from the earlier run, and only in this case deliver you a new push notification.
Practically it means that:
- You will receive rest insights starting from 6 in the morning (local time zone of the intallation), but they may be incomplete.
- Whenever new significant data is available we will send additional push notifications with updates until noon. Those notifications will have the same device id, day and room id, but different event id (jti), indicating that data changed.
- Whenever new significant data is available we will remove existing rest intervals for the day and replace them with new rest intervals from newly calculated insights (see Rest Insights API).
Content example
```JSON
{
  "room_id": "aabbb897-3e89-4bad-8a90-d3f41755adb2",
  "device_id": "dc3643b00c09"
  "day": "2024-05-04",
  "total_rest_minutes": 10,
  "no_of_interruptions": 1, 
  "went_to_bed_time": 1714892175, //optional, could be null
  "out_of_bed_time": 1714928175 //optional, could be null
}
```
Description | Field
A unique ID of the device in the place. | device_id
An identifier of the room to which the device is paired. | room_id
The day corresponding to the rest insight. String in ISO8601 format. | day
Total rest time in minutes.  | total_rest_minutes
Number of interruptions in the rest period | no_of_interruptions
The time when the rest period started. A number of seconds since the Unix epoch in UTC. | went_to_bed_time
The time when the rest period ends. A number of seconds since the Unix epoch in UTC. | out_of_bed_time

## Rest Insight for Algorithm V2
Event Type: rest_insight_alg_v2
This event is created whenever a new rest insight and rest events are available. To  retrieve insights and rest events you need to use Rest Insights API.
See the documentation for the insight for algorithm V1 above for additional details.
Content example
```JSON
{
  "algorithm": "v2",
  "zone_id": "ff9bb897-3e89-4bad-8a90-d3f41755adb2",
  "day": "2024-05-04",
  "total_rest_minutes": 10,
  "no_of_interruptions": 1, 
  "went_to_bed_time": 1714892175, //optional, could be null
  "out_of_bed_time": 1714928175 //optional, could be null
}
```
Description | Field
An identifier of the algorithm used to generate rest insight. The value is always “v2”. | algorithm
An identifier of the zone for which the insights are calculated. | zone_id
The day corresponding to the rest insight. String in ISO8601 format. | day
Total rest time in minutes.  | total_rest_minutes
Number of interruptions in the rest period | no_of_interruptions
The time when the rest period started. A number of seconds since the Unix epoch in UTC. | went_to_bed_time
The time when the rest period ends. A number of seconds since the Unix epoch in UTC. | out_of_bed_time

## Device Motion State
Event Type: device_motion_state
This event is created whenever a device supporting localized motion detection (like a PIR sensor, or WiDAR) observes motion state change or a health change.
Content example
```JSON
{
  "room_id": "ff9bb897-3e89-4bad-8a90-d3f41755adb2",
  "device_id": "19a892d7ed6f",
  "is_motion": true,
  "health": "healthy",
  "timestamp_ms": 1715830862563,
}
```
Description | Field
An identifier of the room to which the WiDAR belongs | room_id
An identifier of the device | device_id
A flag indicating if the event happened because motion was detected (true) or because motion was previously detected and is now stopped (false). | is_motion
Indicated the health of the sensing device in the room. See Sensing Health of WiDAR for an explanation of possible values. | health
The time when the event occurred. A number of milliseconds since the Unix epoch in UTC. | timestamp_ms

# Processing Webhooks
You may want to perform the following steps to process nami webhook:
- Implement the endpoint and register it with nami via a support request. Every event type could be delivered to a different endpoint.
- When received a request on the endpoint authenticate it first.
- Perform your business logic. If the logic is heavy we recommend replying to nami first before entering it.
- Quickly reply with 2XX status code. 

## Error Handling
nami expects your webhook endpoint to respond with status codes from the 2XX range. nami will treat any other status codes as errors. A redirect will be considered a failure too. Slow responses over 5 seconds will be treated as errors too.
In case of an error webhook is retried with an exponential backoff up to 4 more times. After 5 failures (original request + 4 retries) the webhook is discarded and will not be delivered again.
Exponential backoff is as follows: 1st retry — in 4 seconds, 2nd — 19 seconds, 3rd — 84 seconds, 4th — 259 seconds.

## Example Request
The example was not obtained using production environment, so the kid in the event would not match with the production keys used by nami.

Keys used in the sample environment:
```JSON
{
   "keys" : [
      {
         "alg" : "ES256",
         "crv" : "P-256",
         "kid" : "1reE1p",
         "kty" : "EC",
         "use" : "sig",
         "x" : "2wECNUK8Agi0AbbKV59aCaNPGj0suJ59fNRlQ7V4xDY",
         "y" : "JtyY9bo1P3OH7a5xtTEJabhGJUbxxb736Iksa6PHQ3k"
      },
      {
         "alg" : "ES256",
         "crv" : "P-256",
         "kid" : "TOU0CP",
         "kty" : "EC",
         "use" : "sig",
         "x" : "iNC1YdnBQmeEy2shwtFYCr1CORg68IAMO8Wdrz45iG8",
         "y" : "d42iXvzBwxyY7muNW11NQcFCA2P_0Azv4i0Ndff3ZKk"
      }
   ]
}
```
Here is an example of a push event. 
```Plain Text
POST http://localhost:3000/webhook

Content-Type: application/jwt

eyJraWQiOiIxcmVFMXAiLCJhbGciOiJFUzI1NiJ9.eyJpc3MiOiJodHRwczovL25hbWkuc3VyZiIsImF1ZCI6InNzYWs4Z3JQUkI5a2FKaSIsImV4cCI6MTc2MTU1NzY0MSwianRpIjoiNTJmZmU1Y2YtZmZkMC00MjJmLWE1M2YtNmU2MTE3MWY2YWViIiwicGxhY2VfaWQiOjEyLCJldmVudF90eXBlIjoiZGV2aWNlX3N0YXRlIiwiZXZlbnQiOnsiZGV2aWNlX2lkIjoiZGMzNjQzYjAwYzA1Iiwib25saW5lIjp0cnVlLCJzdGF0ZSI6eyJvbiI6dHJ1ZX0sInByZXZpb3VzX2RhdGEiOnsib25saW5lIjp0cnVlLCJzdGF0ZSI6eyJvbiI6ZmFsc2V9fSwiZXZlbnRfdGltZV9tcyI6MTY0NTA5MzI5OTAyNn19.A0QBR_ywn5p2hLJdsTkbXAeIsvjr-SOk0BmlXwwle_RlqJ1fnka-_lqEEVG5pt2mOCtTnarPYIi7nj8HuYHG2Q
```
- Request will be delivered to a URL of your choice.
- The event JWT payload is transmitted in the body of the request.
The following data is encoded into JWT token above.
Header
```JSON
{
  "kid": "1reE1p",
  "alg": "ES256"
}
```
Payload
```JSON
{
  "iss": "https://nami.surf",
  "aud": "ssak8grPRB9kaJi",
  "exp": 1761557641,
  "jti": "52ffe5cf-ffd0-422f-a53f-6e61171f6aeb",
  "place_id": 12,
  "event_type": "device_state",
  "event": {
    "device_id": "dc3643b00c05",
    "online": true,
    "state": {
      "on": true
    },
    "previous_data": {
      "online": true,
      "state": {
        "on": false
      }
    },
    "event_time_ms": 1645093299026
  }
}
```

## Authenticating Payload
Events are encoded as JSON Web Tokens (JWS), and you can use their properties to check authenticity of requests, as well as protect against replays.
To verify the event before processing it further:
- Verify that the token is signed using algorithm ES256 — ECDSA using P-256 and SHA-256.
- Verify that the token was signed by one of nami’s public keys using kid from the header and information about nami public keys.
- verify that iss claim points to nami.
- Verify that aud claim matches client_id issued to you by nami
- Verify that the current time is earlier than the exp claim of the token.
- Verify that place_id (sub for earlier integration) claim matches one of the places your integration manages.

## Retrieving nami Public Keys API
This API call allows you to retrieve public keys used by nami to sign event payloads. The response is a list of keys formatted according to RFC 7517 (JWK).
Request URL https://app.nami.surf/auth/keys
Request Method: GET
Auth required: none

### Success Response
HTTP Response Code: 200 OK
Content example
```JSON
{
  "keys": [
    {
      "kid": "YEkowq",
      "use": "sig",
      "kty": "EC",
      "alg": "EC",
      "crv": "P-256",
      "x": "lPjlPp8QnoZfl3Vd_CN7ivT1EoxM-J3exiSjEBPVh2E",
      "y": "YU3qHj6mvWjyymGYLrcHxR2i2UZ2PFULBr2B5DXqIY8"
    },
    {
      "kid": "X1aTJZ",
      "use": "sig",
      "kty": "EC",
      "alg": "EC",
      "crv": "P-256",
      "x": "X2TQBRbEPs7o-jF2d1NAR67P0Ohac59DQOVgXsqRhTc",
      "y": "Zomu9xoSgafZl8xEvicAQb7OHi4xfyQ-cdxQAoyKp_0"
    }
  ]
}
```
