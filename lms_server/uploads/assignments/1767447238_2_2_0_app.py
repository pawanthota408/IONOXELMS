import pandas as pd
import numpy as np
import matplotlib.pyplot as plt
from sklearn.model_selection import train_test_split
from sklearn.linear_model import LinearRegression
from sklearn.tree import DecisionTreeRegressor
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score

# 1. & 2. Data Preparation & Exploration
print("--- Data Preparation & Exploration ---")
df = pd.read_csv('house_prices.csv')
print("Dataset Head:")
print(df.head())
print("\nDataset Info:")
print(df.info())
print("\nDataset Description:")
print(df.describe())

# 3. Feature Selection
X = df[['Area', 'Bedrooms', 'Age']]
y = df['Price']

# 4. Data Partitioning
# random_state is important to ensure reproducibility. 
# It ensures that we get the same train/test split every time we run the code.
X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.3, random_state=42)

# 5. & 6. Model Implementation & Training
print("\n--- Model Implementation & Training ---")
models = {
    'Linear Regression': LinearRegression(),
    'Decision Tree': DecisionTreeRegressor(random_state=42),
    'Random Forest': RandomForestRegressor(random_state=42)
}

results = {}

for name, model in models.items():
    model.fit(X_train, y_train)
    y_pred = model.predict(X_test)
    
    mae = mean_absolute_error(y_test, y_pred)
    mse = mean_squared_error(y_test, y_pred)
    r2 = r2_score(y_test, y_pred)
    
    results[name] = {'MAE': mae, 'MSE': mse, 'R2': r2, 'Model': model}
    
    print(f"\n{name} Metrics:")
    print(f"MAE: {mae:.2f}")
    print(f"MSE: {mse:.2f}")
    print(f"R2 Score: {r2:.4f}")

# 7. Visualization (Actual vs Predicted for Random Forest)
rf_model = results['Random Forest']['Model']
y_pred_rf = rf_model.predict(X_test)

plt.figure(figsize=(8, 6))
plt.scatter(y_test, y_pred_rf, color='blue', alpha=0.6, label='Predicted')
# Plotting the ideal 1:1 line
min_val = min(min(y_test), min(y_pred_rf))
max_val = max(max(y_test), max(y_pred_rf))
plt.plot([min_val, max_val], [min_val, max_val], 'r--', lw=2, label='Perfect Fit')

plt.xlabel('Actual Price')
plt.ylabel('Predicted Price')
plt.title('Actual vs Predicted Prices (Random Forest)')
plt.legend()
plt.grid(True)
plt.savefig('rf_results.png')
print("\nScatter plot saved as 'rf_results.png'")

# 8. Real-World Application (Prediction)
print("\n--- Real-World Application ---")
# Details: Area 1600, Bedrooms 3, Age 4
input_data = pd.DataFrame([[1600, 3, 4]], columns=['Area', 'Bedrooms', 'Age'])

# Find best model based on R2 score (ignoring negative R2 for selection logic if any, but simplified here)
best_model_name = max(results, key=lambda x: results[x]['R2'])
best_model = results[best_model_name]['Model']

print(f"Best performing model: {best_model_name}")

prediction = best_model.predict(input_data)[0]
print(f"Predicted Price for house (Area: 1600, Bedrooms: 3, Age: 4): ${prediction:,.2f}")
