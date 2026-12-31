import pandas as pd
import numpy as np
from sklearn.model_selection import train_test_split
from sklearn.linear_model import LinearRegression
from sklearn.ensemble import RandomForestRegressor
from sklearn.metrics import mean_absolute_error

def run_supervised_learning():
    print("\n--- Part B: Supervised Learning ---")
    
    # 6. Use cluster labels as input features
    try:
        df = pd.read_csv('student_data_with_clusters.csv')
    except FileNotFoundError:
        print("Error: student_data_with_clusters.csv not found. Please run part_a_unsupervised.py first.")
        return

    # Prepare features and target
    # Converting 'practice_frequency' to numeric again as it might have been read back as string if we didn't save the numeric one 
    # (Actually we saved 'practice_numeric' in Part A, let's use it relative to the file content).
    # If Part A saved 'practice_numeric', we use it. If not, we map again.
    if 'practice_numeric' not in df.columns:
         practice_map = {'Daily': 3, 'Weekly': 2, 'Rarely': 1}
         df['practice_numeric'] = df['practice_frequency'].map(practice_map)

    # Input features include the new 'cluster' label
    features = ['study_hours', 'quiz_attempts', 'attendance', 'assignments_done', 'practice_numeric', 'past_score', 'cluster']
    X = df[features]
    y = df['final_score']

    # 7. Train a regression model to predict final score
    X_train, X_test, y_train, y_test = train_test_split(X, y, test_size=0.2, random_state=42)

    # Linear Regression
    lr = LinearRegression()
    lr.fit(X_train, y_train)
    y_pred_lr = lr.predict(X_test)

    # 8. Evaluate the model using MAE
    mae_lr = mean_absolute_error(y_test, y_pred_lr)
    print(f"Linear Regression MAE: {mae_lr:.2f}")

    # 10. Compare Linear Regression vs Random Forest
    rf = RandomForestRegressor(n_estimators=100, random_state=42)
    rf.fit(X_train, y_train)
    y_pred_rf = rf.predict(X_test)
    mae_rf = mean_absolute_error(y_test, y_pred_rf)
    print(f"Random Forest MAE: {mae_rf:.2f}")
    
    if mae_rf < mae_lr:
        print("Random Forest performed better.")
        best_model = rf
    else:
        print("Linear Regression performed better.")
        best_model = lr

    # 9. Convert predicted score into Risk Levels
    # Let's use the full dataset predictions for this demo or just test set. 
    # The requirement simplifies "Convert predicted score into Risk Levels".
    # We'll apply this logic to the test set predictions of the best model.
    
    def get_risk_level(score):
        if score >= 75:
            return 'Low Risk'
        elif score >= 50:
            return 'Medium Risk'
        else:
            return 'High Risk'

    # Create a small dataframe to show results
    results = pd.DataFrame({'Actual': y_test, 'Predicted': best_model.predict(X_test)})
    results['Risk Level'] = results['Predicted'].apply(get_risk_level)
    
    print("\nSample Predictions with Risk Levels:")
    print(results.head())
    
    # Save results
    results.to_csv('predictions_risk_levels.csv', index=False)
    print("Saved predictions to 'predictions_risk_levels.csv'.")

if __name__ == "__main__":
    run_supervised_learning()
