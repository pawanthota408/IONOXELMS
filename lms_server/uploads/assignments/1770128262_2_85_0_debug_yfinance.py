import yfinance as yf
import pandas as pd

try:
    data = yf.download('TCS.NS', start='2015-01-01', end='2023-12-31')
    print("Columns:", data.columns)
    print("Head:\n", data.head())
    print("Types:\n", data.dtypes)
    
    # Check simple access
    close = data['Close']
    print("Close Head:\n", close.head())
except Exception as e:
    print(e)
