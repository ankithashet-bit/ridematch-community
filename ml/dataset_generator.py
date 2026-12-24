#!/usr/bin/env python3
"""
RideMatch - AI Demand Forecasting Dataset Generator
Generates realistic historical demand telemetry for 12 Mysuru zones over 30 days.

Covers real Mysuru demand patterns:
- Zone 7 (Palace & Central Bus Stand): High base demand + massive weekend/tourist surges
- Zone 6 (Railway Station): Morning (6-8 AM) & Evening (7-9 PM) train schedule arrival pulses
- Zone 9 (Hebbal / Infosys Campus): Tech commute (Morning in, Evening out)
- Zone 4 (Chamundi Hill): Morning pilgrimage (6-9 AM), weekend sightseeing
- Zone 8 (Zoo & Karanji Lake): Midday tourist peaks (11 AM - 4 PM)
- Residential Zones (1, 2, 5): Morning outbound, evening inbound

All records clearly tagged with `is_simulated = 1` for transparency.
"""

import json
import math
import os
import random
from datetime import datetime, timedelta

ZONE_PROFILES = {
    1: {"name": "Saraswathipuram / Bogadi", "type": "residential", "base": 3.0, "morning_commute": 2.2, "evening_commute": 1.6, "weekend_mult": 0.9},
    2: {"name": "Kuvempunagar / Ramakrishnanagar", "type": "residential", "base": 3.5, "morning_commute": 2.4, "evening_commute": 1.7, "weekend_mult": 0.9},
    3: {"name": "J.P. Nagar / Vidyaranyapuram", "type": "mixed", "base": 2.8, "morning_commute": 1.8, "evening_commute": 1.8, "weekend_mult": 1.0},
    4: {"name": "Chamundi Hill / Lalitha Mahal", "type": "tourist_pilgrim", "base": 1.5, "morning_pilgrim": 3.2, "weekend_mult": 2.6},
    5: {"name": "Gokulam / Jayalakshmipuram", "type": "cafes_residential", "base": 3.2, "morning_commute": 1.9, "evening_commute": 2.2, "weekend_mult": 1.4},
    6: {"name": "Railway Station / Yadavagiri", "type": "transit", "base": 4.5, "train_morning": 3.0, "train_evening": 2.8, "weekend_mult": 1.3},
    7: {"name": "Mysore Palace / Central Bus Stand", "type": "commercial_tourist", "base": 5.8, "commute_mult": 2.0, "weekend_mult": 2.8},
    8: {"name": "Mysore Zoo / Karanji Lake", "type": "tourist", "base": 2.2, "day_tourist": 2.8, "weekend_mult": 2.5},
    9: {"name": "Hebbal Industrial / Infosys", "type": "tech_hub", "base": 3.0, "morning_commute": 3.5, "evening_commute": 3.8, "weekend_mult": 0.3},
    10: {"name": "Bannimantap / Bamboo Bazaar", "type": "commercial", "base": 2.4, "day_business": 1.8, "weekend_mult": 0.8},
    11: {"name": "Mandi Mohalla / N.R. Mohalla", "type": "market", "base": 3.0, "day_market": 2.1, "weekend_mult": 1.2},
    12: {"name": "Ring Road North / Kesare", "type": "peripheral", "base": 1.8, "transit": 1.4, "weekend_mult": 0.9}
}

WEATHER_CHOICES = ["clear", "clear", "clear", "clear", "overcast", "rain"]

def compute_realistic_demand(zone_id, dt, weather):
    profile = ZONE_PROFILES.get(zone_id, ZONE_PROFILES[1])
    base = profile["base"]
    hour = dt.hour
    minute = dt.minute
    dow = dt.weekday() # 0 = Monday, 6 = Sunday
    is_weekend = dow in (5, 6)

    # Time-of-day multiplier
    tod_mult = 1.0

    # Tech & Residential Commute Patterns
    if 8 <= hour <= 10:
        # Morning rush hour
        if zone_id == 9: # Tech hub receiving workers
            tod_mult *= profile.get("morning_commute", 2.5) if not is_weekend else 0.5
        elif zone_id in (1, 2, 5): # Residential leaving home
            tod_mult *= profile.get("morning_commute", 2.0) if not is_weekend else 0.8
        elif zone_id == 4: # Morning Chamundi hill pilgrimage
            tod_mult *= profile.get("morning_pilgrim", 2.5)
        elif zone_id == 6: # Morning trains arrival
            tod_mult *= profile.get("train_morning", 2.5)
    elif 17 <= hour <= 20:
        # Evening rush hour
        if zone_id == 9: # Leaving tech hub
            tod_mult *= profile.get("evening_commute", 3.0) if not is_weekend else 0.4
        elif zone_id in (1, 2, 5): # Arriving back at residential
            tod_mult *= profile.get("evening_commute", 1.8)
        elif zone_id == 6: # Evening trains
            tod_mult *= profile.get("train_evening", 2.4)
        elif zone_id == 7: # Palace illuminated / city center shopping
            tod_mult *= 2.2
    elif 11 <= hour <= 16:
        # Midday tourist and retail
        if zone_id in (7, 8):
            tod_mult *= profile.get("day_tourist", 2.2)
        elif zone_id in (10, 11):
            tod_mult *= profile.get("day_market", 1.8)
    elif 0 <= hour <= 5:
        # Late night drop-off
        tod_mult *= 0.25

    # Weekend effect
    if is_weekend:
        tod_mult *= profile.get("weekend_mult", 1.0)
    else:
        tod_mult *= 1.0

    # Weather impact
    if weather == "rain":
        tod_mult *= 1.45 # +45% ride demand in rain
    elif weather == "overcast":
        tod_mult *= 1.10

    # Poisson-like variation
    expected = max(0.5, base * tod_mult)
    noise = random.gauss(0, 0.6)
    actual_demand = max(0, int(round(expected + noise)))

    # Realistic idle drivers available in this zone
    # Usually around 2-8 drivers depending on zone importance
    base_drivers = int(round(profile["base"] * random.uniform(0.6, 1.4)))
    available_drivers = max(0, base_drivers + random.randint(-1, 2))

    return actual_demand, available_drivers

def generate_dataset(days=30, interval_hours=1):
    now = datetime.now()
    start_date = now - timedelta(days=days)
    records = []

    current = start_date
    while current <= now:
        hour = current.hour
        minute = (current.minute // 30) * 30
        dow = current.weekday()
        # Weather has continuity: pick per 6-hour block
        random.seed(int(current.timestamp()) // (6 * 3600))
        block_weather = random.choice(WEATHER_CHOICES)
        # Restore random seed
        random.seed()

        for zone_id in range(1, 13):
            demand, drivers = compute_realistic_demand(zone_id, current, block_weather)
            records.append({
                "zone_id": zone_id,
                "recorded_at": current.strftime("%Y-%m-%d %H:%M:%S"),
                "day_of_week": dow,
                "hour": hour,
                "minute": minute,
                "ride_requests": demand,
                "available_drivers": drivers,
                "weather": block_weather,
                "is_simulated": 1
            })

        current += timedelta(hours=interval_hours)

    return records

def export_to_files(records):
    base_dir = os.path.dirname(os.path.abspath(__file__))
    json_path = os.path.join(base_dir, "training_data.json")

    with open(json_path, "w", encoding="utf-8") as f:
        json.dump(records, f, indent=2)

    print(f"[Dataset Generator] Successfully saved {len(records)} training samples to: {json_path}")

    # Also generate a seed SQL script for populating `demand_history` table
    sql_path = os.path.join(base_dir, "..", "sql", "seed_demand_history.sql")
    # Take a representative sample of last 7 days (~2,000 rows) for rapid DB seeding
    recent_records = records[-2016:] if len(records) > 2016 else records

    with open(sql_path, "w", encoding="utf-8") as f:
        f.write("-- Seed realistic simulated demand history for 12 Mysuru zones\n")
        f.write("USE `ridematch`;\n")
        f.write("TRUNCATE TABLE `demand_history`;\n")
        f.write("INSERT INTO `demand_history` (`zone_id`, `recorded_at`, `day_of_week`, `hour`, `minute`, `ride_requests`, `available_drivers`, `weather`, `is_simulated`) VALUES\n")
        
        batch = []
        for r in recent_records:
            batch.append(f"({r['zone_id']}, '{r['recorded_at']}', {r['day_of_week']}, {r['hour']}, {r['minute']}, {r['ride_requests']}, {r['available_drivers']}, '{r['weather']}', 1)")
        f.write(",\n".join(batch))
        f.write(";\n")

    print(f"[Dataset Generator] Successfully wrote DB seed SQL ({len(recent_records)} rows) to: {sql_path}")

if __name__ == "__main__":
    print("[Dataset Generator] Generating 30-day realistic historical ride demand for 12 Mysuru zones...")
    records = generate_dataset(days=30, interval_hours=1)
    export_to_files(records)
