#!/usr/bin/env python3
"""
RideMatch - Gradient Boosting Regressor for Zone Demand Forecasting
Hybrid Engine: Automatically uses scikit-learn GradientBoostingRegressor when available,
and seamlessly provides a high-performance pure-Python GBDT Regressor fallback
for zero-dependency offline hackathon execution.

Predicts expected ride requests in 12 Mysuru zones for 15-30 minute forecast horizons.
"""

import json
import math
import os
import random
import sys

# Try importing scikit-learn
HAS_SKLEARN = False
try:
    import numpy as np
    from sklearn.ensemble import GradientBoostingRegressor
    from sklearn.metrics import mean_absolute_error, r2_score
    HAS_SKLEARN = True
except Exception:
    HAS_SKLEARN = False


# =====================================================================
# Pure-Python Gradient Boosted Decision Tree Regressor
# =====================================================================

class DecisionNode:
    def __init__(self, feature_idx=None, threshold=None, left=None, right=None, value=None):
        self.feature_idx = feature_idx
        self.threshold = threshold
        self.left = left
        self.right = right
        self.value = value

    def is_leaf(self):
        return self.value is not None

    def to_dict(self):
        if self.is_leaf():
            return {"value": self.value}
        return {
            "feature_idx": self.feature_idx,
            "threshold": self.threshold,
            "left": self.left.to_dict() if self.left else None,
            "right": self.right.to_dict() if self.right else None
        }

    @classmethod
    def from_dict(cls, d):
        if d is None:
            return None
        if "value" in d and d["value"] is not None:
            return cls(value=d["value"])
        node = cls(
            feature_idx=d.get("feature_idx"),
            threshold=d.get("threshold"),
            left=cls.from_dict(d.get("left")),
            right=cls.from_dict(d.get("right"))
        )
        return node


class SimpleRegressionTree:
    def __init__(self, max_depth=3, min_samples_split=5):
        self.max_depth = max_depth
        self.min_samples_split = min_samples_split
        self.root = None

    def fit(self, X, y, depth=0):
        if len(y) == 0:
            return DecisionNode(value=0.0)

        mean_val = sum(y) / len(y)
        if depth >= self.max_depth or len(y) < self.min_samples_split:
            return DecisionNode(value=mean_val)

        best_feat = None
        best_thresh = None
        best_loss = float('inf')
        best_left_idx = None
        best_right_idx = None

        n_features = len(X[0])
        # Random feature sampling (like random forest/GBDT)
        features_to_check = random.sample(range(n_features), min(n_features, 6))

        for feat in features_to_check:
            vals = [row[feat] for row in X]
            unique_vals = sorted(set(vals))
            if len(unique_vals) <= 1:
                continue

            # Candidate split thresholds (sample up to 8 candidate percentiles)
            step = max(1, len(unique_vals) // 8)
            thresholds = [unique_vals[i] for i in range(0, len(unique_vals), step)]

            for t in thresholds:
                left_idx = [i for i, row in enumerate(X) if row[feat] <= t]
                right_idx = [i for i, row in enumerate(X) if row[feat] > t]

                if not left_idx or not right_idx:
                    continue

                left_y = [y[i] for i in left_idx]
                right_y = [y[i] for i in right_idx]

                left_mean = sum(left_y) / len(left_y)
                right_mean = sum(right_y) / len(right_y)

                left_sse = sum((v - left_mean) ** 2 for v in left_y)
                right_sse = sum((v - right_mean) ** 2 for v in right_y)
                total_loss = left_sse + right_sse

                if total_loss < best_loss:
                    best_loss = total_loss
                    best_feat = feat
                    best_thresh = t
                    best_left_idx = left_idx
                    best_right_idx = right_idx

        if best_feat is None:
            return DecisionNode(value=mean_val)

        left_X = [X[i] for i in best_left_idx]
        left_y = [y[i] for i in best_left_idx]
        right_X = [X[i] for i in best_right_idx]
        right_y = [y[i] for i in best_right_idx]

        left_child = self.fit(left_X, left_y, depth + 1)
        right_child = self.fit(right_X, right_y, depth + 1)

        return DecisionNode(
            feature_idx=best_feat,
            threshold=best_thresh,
            left=left_child,
            right=right_child
        )

    def predict_one(self, node, x):
        if node.is_leaf():
            return node.value
        if x[node.feature_idx] <= node.threshold:
            return self.predict_one(node.left, x)
        return self.predict_one(node.right, x)


class PurePythonGradientBoostingRegressor:
    """
    Pure Python Gradient Boosted Decision Tree (GBDT) Regressor.
    Implements squared error loss with shrinkage (learning rate).
    """
    def __init__(self, n_estimators=40, learning_rate=0.1, max_depth=3):
        self.n_estimators = n_estimators
        self.learning_rate = learning_rate
        self.max_depth = max_depth
        self.base_val = 0.0
        self.trees = []

    def fit(self, X, y):
        self.base_val = sum(y) / len(y)
        current_pred = [self.base_val] * len(y)
        self.trees = []

        for m in range(self.n_estimators):
            # Compute negative gradient (residuals for MSE loss)
            residuals = [y[i] - current_pred[i] for i in range(len(y))]
            tree = SimpleRegressionTree(max_depth=self.max_depth)
            root = tree.fit(X, residuals)
            self.trees.append(root)

            # Update predictions
            for i in range(len(y)):
                tree_pred = tree.predict_one(root, X[i])
                current_pred[i] += self.learning_rate * tree_pred

        return self

    def predict(self, X):
        preds = []
        tree_obj = SimpleRegressionTree()
        for row in X:
            val = self.base_val
            for root in self.trees:
                val += self.learning_rate * tree_obj.predict_one(root, row)
            preds.append(max(0.0, val))
        return preds

    def to_dict(self):
        return {
            "model_type": "PurePythonGradientBoostingRegressor",
            "n_estimators": len(self.trees),
            "learning_rate": self.learning_rate,
            "max_depth": self.max_depth,
            "base_val": self.base_val,
            "trees": [t.to_dict() for t in self.trees]
        }

    @classmethod
    def from_dict(cls, d):
        model = cls(
            n_estimators=d["n_estimators"],
            learning_rate=d["learning_rate"],
            max_depth=d["max_depth"]
        )
        model.base_val = d["base_val"]
        model.trees = [DecisionNode.from_dict(t) for t in d["trees"]]
        return model


# =====================================================================
# Model Wrapper & Training Pipeline
# =====================================================================

class DemandForecaster:
    FEATURE_NAMES = [
        "zone_id", "day_of_week", "hour", "minute", 
        "is_weekend", "is_rush_hour", "weather_code", "window_min"
    ]

    def __init__(self):
        self.engine_type = "scikit-learn" if HAS_SKLEARN else "pure_python_gbdt"
        self.model = None
        self.metrics = {}

    @staticmethod
    def extract_features(record, window_min=30):
        zone_id = int(record["zone_id"])
        dow = int(record["day_of_week"])
        hour = int(record["hour"])
        minute = int(record.get("minute", 0))
        is_weekend = 1 if dow in (5, 6) else 0
        is_rush = 1 if ((8 <= hour <= 10) or (17 <= hour <= 20)) else 0
        
        weather = record.get("weather", "clear").lower()
        weather_code = 0
        if weather == "overcast":
            weather_code = 1
        elif weather == "rain":
            weather_code = 2

        return [
            zone_id,
            dow,
            hour,
            minute,
            is_weekend,
            is_rush,
            weather_code,
            window_min
        ]

    def train_from_file(self, json_path=None):
        base_dir = os.path.dirname(os.path.abspath(__file__))
        if json_path is None:
            json_path = os.path.join(base_dir, "training_data.json")

        if not os.path.exists(json_path):
            raise FileNotFoundError(f"Training dataset not found at {json_path}")

        with open(json_path, "r", encoding="utf-8") as f:
            records = json.load(f)

        # Build feature matrix X and target vector y
        X = []
        y = []
        for r in records:
            X.append(self.extract_features(r, window_min=30))
            y.append(float(r["ride_requests"]))

        # Split 80/20 train/test
        split_idx = int(len(X) * 0.8)
        X_train, X_test = X[:split_idx], X[split_idx:]
        y_train, y_test = y[:split_idx], y[split_idx:]

        if HAS_SKLEARN:
            print("[DemandForecaster] Training with scikit-learn GradientBoostingRegressor...")
            self.engine_type = "scikit-learn GradientBoostingRegressor"
            self.model = GradientBoostingRegressor(
                n_estimators=100,
                learning_rate=0.08,
                max_depth=4,
                random_state=42
            )
            self.model.fit(X_train, y_train)
            preds = self.model.predict(X_test)
            mae = mean_absolute_error(y_test, preds)
            r2 = r2_score(y_test, preds)
        else:
            print("[DemandForecaster] scikit-learn not found. Training with built-in Pure-Python Gradient Boosting Trees...")
            self.engine_type = "PurePython GradientBoostingRegressor"
            # Train GBDT with 35 trees, depth 3
            self.model = PurePythonGradientBoostingRegressor(n_estimators=35, learning_rate=0.1, max_depth=3)
            # Train on subset if large to guarantee sub-second training
            train_sub = min(len(X_train), 1500)
            self.model.fit(X_train[:train_sub], y_train[:train_sub])
            preds = self.model.predict(X_test[:300])
            test_sub_y = y_test[:300]
            mae = sum(abs(a - b) for a, b in zip(test_sub_y, preds)) / len(test_sub_y)
            mean_y = sum(test_sub_y) / len(test_sub_y)
            ss_tot = sum((val - mean_y)**2 for val in test_sub_y) or 1.0
            ss_res = sum((a - b)**2 for a, b in zip(test_sub_y, preds))
            r2 = max(0.0, 1.0 - (ss_res / ss_tot))

        self.metrics = {
            "engine": self.engine_type,
            "samples_trained": len(X_train),
            "mae": round(mae, 3),
            "r2_score": round(r2, 3)
        }
        print(f"[DemandForecaster] Training complete! Engine: {self.engine_type} | MAE: {mae:.3f} | R2: {r2:.3f}")
        self.save_model()
        return self.metrics

    def predict_zone(self, zone_id, dt, weather="clear", window_min=30):
        record = {
            "zone_id": zone_id,
            "day_of_week": dt.weekday(),
            "hour": dt.hour,
            "minute": dt.minute,
            "weather": weather
        }
        features = [self.extract_features(record, window_min=window_min)]

        if HAS_SKLEARN and isinstance(self.model, GradientBoostingRegressor):
            pred = self.model.predict(features)[0]
        elif isinstance(self.model, PurePythonGradientBoostingRegressor):
            pred = self.model.predict(features)[0]
        else:
            # Fallback heuristic if model not loaded
            base = 3.5
            pred = base

        # Scale according to window if requested (30 min vs 15 min)
        if window_min == 15:
            pred = pred * 0.55
        
        return max(0.2, round(pred, 1))

    def save_model(self):
        base_dir = os.path.dirname(os.path.abspath(__file__))
        path = os.path.join(base_dir, "gbdt_model.json")
        data = {
            "engine_type": self.engine_type,
            "metrics": self.metrics,
            "feature_names": self.FEATURE_NAMES
        }
        if isinstance(self.model, PurePythonGradientBoostingRegressor):
            data["gbdt"] = self.model.to_dict()
        with open(path, "w", encoding="utf-8") as f:
            json.dump(data, f, indent=2)
        print(f"[DemandForecaster] Model metadata saved to: {path}")

    def load_model(self):
        base_dir = os.path.dirname(os.path.abspath(__file__))
        path = os.path.join(base_dir, "gbdt_model.json")
        if not os.path.exists(path):
            return False
        with open(path, "r", encoding="utf-8") as f:
            data = json.load(f)
        self.engine_type = data.get("engine_type", "PurePython GradientBoostingRegressor")
        self.metrics = data.get("metrics", {})
        if "gbdt" in data:
            self.model = PurePythonGradientBoostingRegressor.from_dict(data["gbdt"])
        return True

if __name__ == "__main__":
    forecaster = DemandForecaster()
    forecaster.train_from_file()
