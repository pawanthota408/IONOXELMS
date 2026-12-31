import yfinance as yf
import pandas as pd
import numpy as np
import matplotlib.pyplot as plt
from sklearn.preprocessing import MinMaxScaler
from sklearn.metrics import mean_squared_error
from tensorflow.keras.models import Sequential
from tensorflow.keras.layers import LSTM, Dense
import os
import math

# Configuration
TICKER = 'TCS.NS'
START_DATE = '2015-01-01'
END_DATE = '2023-12-31'
FILENAME = 'stock_data.csv'
SEQ_LENGTH = 10  # Window size

def download_data():
    """Downloads stock data and saves to CSV."""
    print(f"Downloading data for {TICKER}...")
    df = yf.download(TICKER, start=START_DATE, end=END_DATE)
    if df.empty:
        raise ValueError("No data downloaded.")
    
    # Fix for yfinance returning MultiIndex columns
    if isinstance(df.columns, pd.MultiIndex):
        df.columns = df.columns.get_level_values(0)
    
    df.to_csv(FILENAME)
    print(f"Data saved to {FILENAME}")
    return df

def initial_exploration(df):
    """Performs initial exploration."""
    print("\n--- Initial Exploration ---")
    print("Head:\n", df.head())
    print("\nInfo:")
    print(df.info())
    print("\nDescribe:\n", df.describe())
    print(f"\nDate Range: {df.index.min()} to {df.index.max()}")
    print(f"Min Closing Price: {df['Close'].min()}")
    print(f"Max Closing Price: {df['Close'].max()}")

def feature_selection_and_scaling(df):
    """Selects Close price and scales it."""
    print("\n--- Feature Selection & Normalization ---")
    # Feature Selection: Only Close price
    data = df['Close'].values.reshape(-1, 1)
    
    # Normalization: range 0-1
    scaler = MinMaxScaler(feature_range=(0, 1))
    scaled_data = scaler.fit_transform(data)
    
    return scaled_data, scaler

def create_sequences(data, seq_length):
    """Converts time-series into sequences."""
    print(f"\n--- Sequence Creation (Window Size: {seq_length}) ---")
    X, y = [], []
    for i in range(len(data) - seq_length):
        X.append(data[i:i+seq_length])
        y.append(data[i+seq_length])
    return np.array(X), np.array(y)

def train_test_split_func(X, y):
    """Splits data into training and testing sets."""
    print("\n--- Train/Test Split ---")
    # 80% Training, 20% Testing
    train_size = int(len(X) * 0.8)
    
    # No shuffling for time-series!
    X_train, X_test = X[:train_size], X[train_size:]
    y_train, y_test = y[:train_size], y[train_size:]
    
    print(f"Train Shape: {X_train.shape}, Test Shape: {X_test.shape}")
    return X_train, y_train, X_test, y_test

def build_model(input_shape):
    """Builds the LSTM model."""
    print("\n--- Building LSTM Model ---")
    model = Sequential([
        LSTM(50, return_sequences=True, input_shape=input_shape),
        LSTM(50, return_sequences=False),
        Dense(1)
    ])
    model.compile(optimizer='adam', loss='mean_squared_error')
    model.summary()
    return model

def train_model(model, X_train, y_train, epochs=30):
    """Trains the model."""
    print(f"\n--- Training Model ({epochs} epochs) ---")
    history = model.fit(X_train, y_train, epochs=epochs, batch_size=32, validation_split=0.1, verbose=1)
    return history

def evaluate_model(model, X_train, y_train, X_test, y_test, scaler):
    """Evaluates the model and calculates RMSE."""
    print("\n--- Evaluation ---")
    train_predict = model.predict(X_train)
    test_predict = model.predict(X_test)
    
    # Inverse Transform
    train_predict = scaler.inverse_transform(train_predict)
    y_train_orig = scaler.inverse_transform(y_train)
    test_predict = scaler.inverse_transform(test_predict)
    y_test_orig = scaler.inverse_transform(y_test)
    
    # Calculate RMSE
    train_rmse = math.sqrt(mean_squared_error(y_train_orig[:,0], train_predict[:,0]))
    test_rmse = math.sqrt(mean_squared_error(y_test_orig[:,0], test_predict[:,0]))
    
    print(f'Train RMSE: {train_rmse:.2f}')
    print(f'Test RMSE: {test_rmse:.2f}')
    
    return train_predict, test_predict

def visualize_results(df, train_predict, test_predict, seq_length, train_size):
    """Plots the actual vs predicted prices."""
    print("\n--- Visualization ---")
    
    # Create empty arrays to plot
    # Shift train predictions for plotting
    train_plot = np.empty_like(df['Close'].values.reshape(-1, 1))
    train_plot[:, :] = np.nan
    train_plot[seq_length:seq_length+len(train_predict), :] = train_predict
    
    # Shift test predictions for plotting
    test_plot = np.empty_like(df['Close'].values.reshape(-1, 1))
    test_plot[:, :] = np.nan
    # Test predictions start after train_size + seq_length
    # Note: train_size comes from X_train size, which is based on (len(data) - seq_length) * 0.8
    # Let's align based on indexing
    # Global index:
    # Data range: 0 to len(df)
    # X range: 0 to len(df)-seq_length
    # Split index: train_size
    # Test start in X: train_size
    # Test start in DF: train_size + seq_length
    
    test_start_index = seq_length + len(train_predict)
    test_plot[test_start_index:test_start_index+len(test_predict), :] = test_predict
    
    plt.figure(figsize=(12, 6))
    plt.plot(df['Close'].values, label='Actual Stock Price')
    plt.plot(train_plot, label='Train Predictions')
    plt.plot(test_plot, label='Test Predictions')
    plt.title(f'{TICKER} Stock Price Prediction')
    plt.xlabel('Time')
    plt.ylabel('Stock Price')
    plt.legend()
    plt.savefig('stock_prediction_plot.png')
    print("Plot saved to stock_prediction_plot.png")
    # plt.show() # Not showing in headless env

def predict_future(model, last_sequence, scaler):
    """Predicts the next day's price."""
    print("\n--- Future Prediction ---")
    # last_sequence shape: (seq_length, 1) -> reshape to (1, seq_length, 1)
    input_seq = last_sequence.reshape(1, SEQ_LENGTH, 1)
    prediction = model.predict(input_seq)
    prediction_price = scaler.inverse_transform(prediction)
    print(f"Predicted Next Day Closing Price: {prediction_price[0][0]:.2f}")
    return prediction_price[0][0]

if __name__ == "__main__":
    # Part 1: Data
    if os.path.exists(FILENAME):
        print(f"Loading data from {FILENAME}...")
        df = pd.read_csv(FILENAME, index_col=0, parse_dates=True)
    else:
        df = download_data()
    
    initial_exploration(df)
    
    # Part 2: Preprocessing
    scaled_data, scaler = feature_selection_and_scaling(df)
    X, y = create_sequences(scaled_data, SEQ_LENGTH)
    X_train, y_train, X_test, y_test = train_test_split_func(X, y)
    
    # Part 3: Model
    # Check if we should load model or train (for now always train as per task)
    model = build_model((X_train.shape[1], 1))
    history = train_model(model, X_train, y_train, epochs=30)
    
    # Part 4: Evaluation
    train_predict, test_predict = evaluate_model(model, X_train, y_train, X_test, y_test, scaler)
    
    # Visualization
    visualize_results(df, train_predict, test_predict, SEQ_LENGTH, len(X_train))
    
    # Part 5: Future Prediction
    # Use the last sequence from the entire dataset
    last_sequence = scaled_data[-SEQ_LENGTH:]
    predict_future(model, last_sequence, scaler)
    
    # Save Model
    model.save('lstm_stock_model.h5')
    print("Model saved.")
