import numpy as np
import pandas as pd
import random

def run_reinforcement_learning():
    print("\n--- Part C: Reinforcement Learning ---")

    # 11. Define states, actions, and rewards
    # States: Risk Levels (0: High Risk, 1: Medium Risk, 2: Low Risk)
    # Actions: 0: Request Help, 1: Practice, 2: Study More
    # Rewards: Improvement in state/score.
    
    states = ["High Risk", "Medium Risk", "Low Risk"] # Mapped to 0, 1, 2
    actions = ["Request Help", "Practice", "Study More"] # Mapped to 0, 1, 2
    
    # State mapping
    state_map = {"High Risk": 0, "Medium Risk": 1, "Low Risk": 2}
    
    # Q-Table Initialization
    # 3 States x 3 Actions
    q_table = np.zeros((len(states), len(actions)))
    
    # Hyperparameters
    alpha = 0.1  # Learning rate
    gamma = 0.9  # Discount factor
    epsilon = 0.1 # Exploration rate

    # Environment Simulation (Simplified)
    # We need a function to get next state and reward based on action
    def step(state_idx, action_idx):
        # Current state
        current_risk = states[state_idx]
        
        # Probabilistic transition based on action
        # Actions generally improve the situation
        # 0: Help -> High chance to improve from High to Medium
        # 1: Practice -> Good for Medium to Low
        # 2: Study -> Good generic improvement
        
        next_state_idx = state_idx
        reward = -1 # Default cost of action
        
        # Logic for transitions
        r = random.random()
        
        if state_idx == 0: # High Risk
            if action_idx == 0: # Request Help
                if r < 0.8: next_state_idx = 1 # Move to Medium
                reward += 10 if next_state_idx == 1 else 0
            elif action_idx == 2: # Study More
                if r < 0.5: next_state_idx = 1
                reward += 5 if next_state_idx == 1 else 0
                
        elif state_idx == 1: # Medium Risk
            if action_idx == 1: # Practice
                if r < 0.7: next_state_idx = 2 # Move to Low
                reward += 10 if next_state_idx == 2 else 0
            elif action_idx == 2: # Study More
                if r < 0.6: next_state_idx = 2
                reward += 8 if next_state_idx == 2 else 0
                
        elif state_idx == 2: # Low Risk
            # Already best, stay here
            reward += 5 # Reward for maintaining
            
        return next_state_idx, reward

    # 13. Implement Q-learning update rule
    print("Training Q-Learning Agent...")
    episodes = 1000
    for _ in range(episodes):
        state_idx = random.randint(0, 2) # Random start
        
        for _ in range(10): # Max steps per episode
            if random.uniform(0, 1) < epsilon:
                action_idx = random.randint(0, 2) # Explore
            else:
                action_idx = np.argmax(q_table[state_idx]) # Exploit
            
            next_state, reward = step(state_idx, action_idx)
            
            # Q-Update Rule
            old_value = q_table[state_idx, action_idx]
            next_max = np.max(q_table[next_state])
            
            new_value = (1 - alpha) * old_value + alpha * (reward + gamma * next_max)
            q_table[state_idx, action_idx] = new_value
            
            state_idx = next_state
            if state_idx == 2: break # Reached goal/terminalish state

    print("\nTrained Q-Table:")
    print(pd.DataFrame(q_table, index=states, columns=actions))

    # 14. Simulate 5 student episodes
    print("\nSimulating 5 Student Episodes (Recommendations):")
    # Let's say we have 5 students starting at 'High Risk'
    for student_id in range(1, 6):
        curr_state_idx = 0 # Start at High Risk
        path = []
        print(f"\nStudent {student_id} (Starts High Risk):")
        
        for t in range(5): # Time steps
            best_action_idx = np.argmax(q_table[curr_state_idx])
            action_name = actions[best_action_idx]
            state_name = states[curr_state_idx]
            
            print(f"  Step {t+1}: State={state_name} -> Recommended Action: {action_name}")
            
            # Simulate taking the action
            next_state_idx, _ = step(curr_state_idx, best_action_idx)
            
            if next_state_idx != curr_state_idx:
                print(f"    -> Improved to {states[next_state_idx]}!")
            
            curr_state_idx = next_state_idx
            if curr_state_idx == 2:
                print("    -> Reached Low Risk (Goal)!")
                break
                
    # 15. Show how recommendations improve over time (Implicit in the simulation showing policy usage)
    print("\nThe Q-Table determines the optimal policy (best study plan) for each state.")

if __name__ == "__main__":
    run_reinforcement_learning()
